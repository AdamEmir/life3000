<?php

namespace App\Modules\Insights\Jobs;

use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Models\ChatMessage;
use App\Modules\Insights\Services\ChatThread;
use App\Modules\Insights\Services\InsightContext;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Tasks\AnswerChat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Answers the user's newest chat question from the summary of their logs and the chat so far, and stores the answer,
 * or the failure, on the pending answer row.
 *
 * Carries only the message id, so failed_jobs never holds user content. One try: the user retries from the page.
 * Dispatched inside the send's transaction; never set afterCommit (the database queue's job row must commit or roll
 * back with the answer row).
 */
class AnswerChatJob implements ShouldQueue
{
    use Queueable;

    /** One try; a retry is the user's choice. */
    public int $tries = 1;

    /**
     * Seconds before the worker kills the job: the longest client timeout an admin may set (150 s) plus 20 s, below
     * DB_QUEUE_RETRY_AFTER (180 s). Fixed, not read from config: a worker may run the job after the timeout changed.
     */
    public int $timeout = 170;

    /** A killed job counts as failed, so failed() marks the answer. */
    public bool $failOnTimeout = true;

    /**
     * Queue the answer to a pending chat message.
     */
    public function __construct(public readonly int $messageId) {}

    /**
     * Answer in the user's current language; nothing happens when the answer is gone (cancelled, cleared) or no
     * longer pending.
     *
     * A history that does not end with a question is stored as Error without a call. An LlmException is stored as its
     * failure code; anything else is reported and stored as Error. The row is only finished while still pending, so
     * a late answer never overwrites a cancelled or timed-out row.
     */
    public function handle(ChatThread $thread, InsightContext $context, AnswerChat $task): void
    {
        $answer = ChatMessage::query()->with('user')->find($this->messageId);

        if ($answer === null || $answer->status !== GenerationStatus::Pending) {
            return;
        }

        try {
            $history = $thread->history($answer);
            $last = end($history);

            if ($last === false || $last->role !== 'user') {
                $answer->markFailed(LlmFailure::Error);

                return;
            }

            $user = $answer->user;
            $reply = $task->run(
                $user,
                $context->forChat($user, $user->today()),
                $history,
                $user->preferredLocale() ?? (string) config('app.locale'),
            );

            $answer->markReady($reply->text);
        } catch (LlmException $e) {
            $answer->markFailed($e->failure);
        } catch (Throwable $e) {
            report($e);
            $answer->markFailed(LlmFailure::Error);
        }
    }

    /**
     * Mark an answer still pending when the worker gave up on the job (Timeout when killed, else Error).
     */
    public function failed(?Throwable $exception): void
    {
        ChatMessage::query()->find($this->messageId)?->markFailed(
            $exception instanceof TimeoutExceededException ? LlmFailure::Timeout : LlmFailure::Error,
        );
    }
}
