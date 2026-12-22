<?php

namespace App\Modules\Insights\Services;

use App\Models\User;
use App\Modules\Insights\Enums\ChatRole;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Exceptions\ChatBusy;
use App\Modules\Insights\Jobs\AnswerChatJob;
use App\Modules\Insights\Models\ChatMessage;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use App\Modules\Llm\Services\LlmLimiter;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The user's chat over their own logs: sends a question and queues its answer, retries, cancels, clears and times
 * out answers, and builds the history sent to the model.
 *
 * One pending answer per user, enforced by the chat_messages_one_pending index; a send or retry that loses a race
 * for it rolls back and reports ChatBusy. The answer row and its job are written in one transaction (the database
 * queue writes its job on the same connection with after_commit off), so neither exists without the other.
 */
class ChatThread
{
    /**
     * @param  LlmLimiter  $limiter  Counts sends and retries against the chat limit
     */
    public function __construct(private readonly LlmLimiter $limiter) {}

    /**
     * Store the user's question and queue its answer.
     *
     * A stale pending answer is timed out first, so a dead worker never blocks the chat.
     *
     * @param  string  $content  The question, trimmed and validated
     * @return ChatMessage The pending answer
     *
     * @throws ChatBusy When another answer is pending (nothing stored)
     * @throws LlmRateLimited When the chat limit is used up (nothing stored)
     */
    public function send(User $user, string $content): ChatMessage
    {
        $this->refresh($user, CarbonImmutable::now());

        if ($user->chatMessages()->where('status', GenerationStatus::Pending->value)->exists()) {
            throw new ChatBusy;
        }

        $this->limiter->hit($user, LlmTask::Chat);

        try {
            return DB::transaction(function () use ($user, $content) {
                $user->chatMessages()->create([
                    'role' => ChatRole::User,
                    'content' => $content,
                    'status' => GenerationStatus::Ready,
                ]);

                $answer = $user->chatMessages()->create([
                    'role' => ChatRole::Assistant,
                    'content' => null,
                    'status' => GenerationStatus::Pending,
                ]);

                AnswerChatJob::dispatch($answer->id);

                return $answer;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ChatBusy;
        }
    }

    /**
     * Ask the model again for a failed answer; any other message is returned unchanged and nothing is queued.
     *
     * A retry refused because another answer is pending does not count against the chat limit.
     *
     * @throws ChatBusy When another answer is pending (the answer stays failed)
     * @throws LlmRateLimited When the chat limit is used up (the answer stays failed)
     */
    public function retry(ChatMessage $answer): ChatMessage
    {
        if ($answer->role !== ChatRole::Assistant || $answer->status !== GenerationStatus::Failed) {
            return $answer;
        }

        $this->refresh($answer->user, CarbonImmutable::now());

        if ($answer->user->chatMessages()->where('status', GenerationStatus::Pending->value)->exists()) {
            throw new ChatBusy;
        }

        $this->limiter->hit($answer->user, LlmTask::Chat);

        try {
            DB::transaction(function () use ($answer) {
                $updated = ChatMessage::query()
                    ->whereKey($answer->id)
                    ->where('status', GenerationStatus::Failed->value)
                    ->update([
                        'status' => GenerationStatus::Pending->value,
                        'error' => null,
                        'updated_at' => CarbonImmutable::now(),
                    ]);

                if ($updated === 1) {
                    AnswerChatJob::dispatch($answer->id);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw new ChatBusy;
        }

        return $answer->refresh();
    }

    /**
     * Delete a pending answer and its question (the user's newest question before it), in one transaction.
     *
     * A job still running for it finds no row and stores nothing.
     */
    public function cancel(ChatMessage $answer): void
    {
        DB::transaction(function () use ($answer) {
            $question = ChatMessage::query()
                ->where('user_id', $answer->user_id)
                ->where('role', ChatRole::User->value)
                ->where('id', '<', $answer->id)
                ->orderByDesc('id')
                ->value('id');

            ChatMessage::query()->whereKey(array_filter([$answer->id, $question]))->delete();
        });
    }

    /**
     * Delete every message of the user's chat.
     */
    public function clear(User $user): void
    {
        $user->chatMessages()->delete();
    }

    /**
     * Report the user's answer that waited for the worker too long as failed (timeout).
     */
    public function refresh(User $user, CarbonImmutable $now): void
    {
        $pending = $user->chatMessages()->where('status', GenerationStatus::Pending->value)->first();

        if ($pending?->isStale($now)) {
            $pending->markFailed(LlmFailure::Timeout);
        }
    }

    /**
     * The chat before an answer, as sent to the model: the user's ready messages older than it, at most
     * insights.chat_history of the newest, then the oldest dropped while their text is over insights.chat_history_chars
     * characters (the newest is always kept).
     *
     * @return list<LlmMessage> Oldest first
     */
    public function history(ChatMessage $answer): array
    {
        $messages = ChatMessage::query()
            ->where('user_id', $answer->user_id)
            ->where('status', GenerationStatus::Ready->value)
            ->where('id', '<', $answer->id)
            ->orderByDesc('id')
            ->limit((int) config('insights.chat_history'))
            ->get(['id', 'role', 'content']);

        $budget = (int) config('insights.chat_history_chars');
        $total = 0;
        $kept = [];

        foreach ($messages as $message) {
            $text = (string) $message->content;
            $total += mb_strlen($text);

            if ($kept !== [] && $total > $budget) {
                break;
            }

            $kept[] = $message->role === ChatRole::User ? LlmMessage::user($text) : LlmMessage::assistant($text);
        }

        return array_reverse($kept);
    }
}
