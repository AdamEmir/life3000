<?php

namespace App\Modules\Insights\Jobs;

use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Models\Insight;
use App\Modules\Insights\Services\InsightContext;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Tasks\GenerateWeeklyInsight;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Writes one claimed weekly insight: summarises the week and stores the model's review, or the failure, on the row.
 *
 * Carries only the insight id, so failed_jobs never holds user content. One try: the user retries from the page.
 * Dispatched inside the claim's transaction; never set afterCommit (the database queue's job row must commit or roll
 * back with the claim).
 */
class GenerateWeeklyInsightJob implements ShouldQueue
{
    use Queueable;

    /** One try; a retry is the user's choice. */
    public int $tries = 1;

    /**
     * Seconds before the worker kills the job: the longest client timeout an admin may set (150 s) plus 20 s, below
     * DB_QUEUE_RETRY_AFTER (180 s). Fixed, not read from config: a worker may run the job after the timeout changed.
     */
    public int $timeout = 170;

    /** A killed job counts as failed, so failed() marks the insight. */
    public bool $failOnTimeout = true;

    /**
     * Queue the writing of a claimed insight.
     */
    public function __construct(public readonly int $insightId) {}

    /**
     * Write the insight in its stored locale; nothing happens when it is gone or no longer pending.
     *
     * An LlmException is stored as its failure code; anything else is reported and stored as Error. The row is only
     * finished while still pending, so a late answer never overwrites a timed-out row.
     */
    public function handle(InsightContext $context, GenerateWeeklyInsight $task): void
    {
        $insight = Insight::query()->with('user')->find($this->insightId);

        if ($insight === null || $insight->status !== GenerationStatus::Pending) {
            return;
        }

        try {
            $body = $task->run($insight->user, $context->forWeek($insight->user, $insight->period_start), $insight->locale);
            $insight->markReady($body->toArray(), LlmTask::WeeklyInsight->model());
        } catch (LlmException $e) {
            $insight->markFailed($e->failure);
        } catch (Throwable $e) {
            report($e);
            $insight->markFailed(LlmFailure::Error);
        }
    }

    /**
     * Mark an insight still pending when the worker gave up on the job (Timeout when killed, else Error).
     */
    public function failed(?Throwable $exception): void
    {
        Insight::query()->find($this->insightId)?->markFailed(
            $exception instanceof TimeoutExceededException ? LlmFailure::Timeout : LlmFailure::Error,
        );
    }
}
