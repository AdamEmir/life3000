<?php

namespace App\Modules\Insights\Reminders;

use App\Models\User;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Models\Insight;
use App\Modules\Reminders\Contracts\ReminderSource;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use Carbon\CarbonImmutable;

/**
 * Announces a weekly insight once it is ready, while it is fresh (ready within insights.push_within_days days).
 * The due key is the week, so each insight is pushed once. The push carries fixed copy only, never model text: a lock
 * screen is readable by anyone nearby.
 */
class WeeklyInsightReady implements ReminderSource
{
    /**
     * {@inheritDoc}
     */
    public function type(): string
    {
        return 'weekly_insight';
    }

    /**
     * {@inheritDoc}
     */
    public function kind(): ReminderKind
    {
        return ReminderKind::Event;
    }

    /**
     * {@inheritDoc}
     */
    public function label(): string
    {
        return __('Weekly insight');
    }

    /**
     * {@inheritDoc}
     */
    public function description(): string
    {
        return __('When your weekly insight is ready, on Monday mornings.');
    }

    /**
     * {@inheritDoc}
     */
    public function defaultEnabled(): bool
    {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function defaultTime(): ?string
    {
        return null;
    }

    /**
     * {@inheritDoc}
     *
     * The user's ready insights that became ready within insights.push_within_days days, newest first. The moment is
     * compared in the app time zone, the zone the timestamps are stored in.
     */
    public function due(User $user, CarbonImmutable $localNow): array
    {
        $since = $localNow->setTimezone((string) config('app.timezone'))->subDays((int) config('insights.push_within_days'));

        $insights = $user->insights()
            ->where('status', GenerationStatus::Ready->value)
            ->where('updated_at', '>=', $since)
            ->latest('updated_at')
            ->latest('id')
            ->get();

        return array_values($insights->map(fn (Insight $insight) => new Reminder(
            "insight:{$insight->id}",
            $insight->period_start->toDateString(),
            __('Your weekly insight is ready'),
            __("Tap to read this week's summary."),
            route('insights.index', absolute: false),
        ))->all());
    }

    /**
     * {@inheritDoc}
     *
     * Several fresh insights are announced as the newest one; the page shows them all.
     */
    public function summary(array $reminders): Reminder
    {
        return $reminders[0];
    }
}
