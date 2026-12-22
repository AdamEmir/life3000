<?php

namespace App\Modules\Insights\Services;

use App\Models\User;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Enums\InsightClaim;
use App\Modules\Insights\Jobs\GenerateWeeklyInsightJob;
use App\Modules\Insights\Models\Insight;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use App\Modules\Llm\Services\LlmLimiter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Decides which local week to write, claims it once and queues GenerateWeeklyInsightJob; retries and times out
 * insights.
 *
 * Claim once: the row is inserted with ON CONFLICT DO NOTHING on insights_one_per_week and the job is dispatched in
 * the same transaction. The database queue writes its job on the same connection with after_commit off, so a crash
 * between them rolls both back and the next run claims the week again.
 */
class WeeklyInsights
{
    /**
     * @param  InsightContext  $context  Counts the logged days of a week
     * @param  LlmLimiter  $limiter  Counts retries against the weekly insight limit
     */
    public function __construct(
        private readonly InsightContext $context,
        private readonly LlmLimiter $limiter,
    ) {}

    /**
     * Whether an AI provider is configured; without one nothing is generated.
     */
    public function available(): bool
    {
        return config('llm.driver') !== null;
    }

    /**
     * The Monday (start of day, local) of the week before the one $localNow is in.
     */
    public function lastCompleteWeek(CarbonImmutable $localNow): CarbonImmutable
    {
        return $localNow->startOfWeek(CarbonInterface::MONDAY)->subWeek()->startOfDay();
    }

    /**
     * The week to write now: the last complete week from this Monday at insights.generate_from (local), else null.
     *
     * Any later moment of the week still targets the same week, so a missed Monday catches up; an older week never.
     */
    public function targetWeek(CarbonImmutable $localNow): ?CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) config('insights.generate_from')));
        $opens = $localNow->startOfWeek(CarbonInterface::MONDAY)->setTime($hour, $minute);

        return $localNow->lt($opens) ? null : $this->lastCompleteWeek($localNow);
    }

    /**
     * Claim the user's week and queue its insight, unless it already exists or has too few logged days.
     *
     * @param  CarbonImmutable  $weekStart  The Monday the week starts on
     */
    public function claim(User $user, CarbonImmutable $weekStart): InsightClaim
    {
        $from = $weekStart->startOfDay();
        $to = $from->addDays(6);

        if ($this->context->loggedDays($user, $from, $to) < (int) config('insights.min_logged_days')) {
            return InsightClaim::TooFewDays;
        }

        return DB::transaction(function () use ($user, $from, $to) {
            $now = CarbonImmutable::now();

            $inserted = Insight::query()->insertOrIgnore([
                'user_id' => $user->id,
                'period_start' => $from->toDateString(),
                'period_end' => $to->toDateString(),
                'status' => GenerationStatus::Pending->value,
                'locale' => $this->locale($user),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted === 0) {
                return InsightClaim::Exists;
            }

            $insight = $user->insights()->where('period_start', $from->toDateString())->sole();

            GenerateWeeklyInsightJob::dispatch($insight->id);

            return InsightClaim::Queued;
        });
    }

    /**
     * Claim and queue the week due now for every user (or only $userId), each in the user's own time zone.
     *
     * A failing user is reported and skipped (its transaction already rolled back), so the next run tries again.
     *
     * @return int Number of insights queued (0 without an AI provider)
     */
    public function generateDue(CarbonImmutable $now, ?int $userId = null): int
    {
        if (! $this->available()) {
            return 0;
        }

        $queued = 0;

        User::query()
            ->when($userId !== null, fn ($query) => $query->whereKey($userId))
            ->chunkById(100, function (Collection $users) use ($now, &$queued) {
                foreach ($users as $user) {
                    try {
                        $week = $this->targetWeek($now->setTimezone($user->timezone));

                        if ($week !== null && $this->claim($user, $week) === InsightClaim::Queued) {
                            $queued++;
                        }
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $queued;
    }

    /**
     * Write a failed insight again, in the user's current language; any other insight is returned unchanged and
     * nothing is queued.
     *
     * @throws LlmRateLimited When the weekly insight limit is used up (the insight stays failed)
     */
    public function retry(Insight $insight): Insight
    {
        if ($insight->status !== GenerationStatus::Failed) {
            return $insight;
        }

        $user = $insight->user;
        $this->limiter->hit($user, LlmTask::WeeklyInsight);

        DB::transaction(function () use ($insight, $user) {
            $updated = Insight::query()
                ->whereKey($insight->id)
                ->where('status', GenerationStatus::Failed->value)
                ->update([
                    'status' => GenerationStatus::Pending->value,
                    'error' => null,
                    'locale' => $this->locale($user),
                    'updated_at' => CarbonImmutable::now(),
                ]);

            if ($updated === 1) {
                GenerateWeeklyInsightJob::dispatch($insight->id);
            }
        });

        return $insight->refresh();
    }

    /**
     * Report an insight that waited for the worker too long as failed (timeout).
     */
    public function refresh(Insight $insight, CarbonImmutable $now): Insight
    {
        if ($insight->isStale($now)) {
            $insight->markFailed(LlmFailure::Timeout);
        }

        return $insight;
    }

    /**
     * The language an insight is written in: the user's, else the app's.
     */
    private function locale(User $user): string
    {
        return $user->preferredLocale() ?? (string) config('app.locale');
    }
}
