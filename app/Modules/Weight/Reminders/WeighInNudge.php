<?php

namespace App\Modules\Weight\Reminders;

use App\Models\User;
use App\Modules\Reminders\Contracts\ReminderSource;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use Carbon\CarbonImmutable;

/**
 * A daily nudge to log weight, only on days with no entry yet.
 */
class WeighInNudge implements ReminderSource
{
    /**
     * {@inheritDoc}
     */
    public function type(): string
    {
        return 'weigh_in';
    }

    /**
     * {@inheritDoc}
     */
    public function kind(): ReminderKind
    {
        return ReminderKind::Nudge;
    }

    /**
     * {@inheritDoc}
     */
    public function label(): string
    {
        return __('Weigh-in reminder');
    }

    /**
     * {@inheritDoc}
     */
    public function description(): string
    {
        return __("A daily nudge to log your weight, only on days you haven't yet.");
    }

    /**
     * {@inheritDoc}
     */
    public function defaultEnabled(): bool
    {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function defaultTime(): ?string
    {
        return '07:00';
    }

    /**
     * {@inheritDoc}
     */
    public function due(User $user, CarbonImmutable $localNow): array
    {
        $today = $localNow->toDateString();

        if ($user->weightEntries()->where('measured_on', $today)->exists()) {
            return [];
        }

        return [new Reminder(
            'weigh_in',
            $today,
            __('Time to weigh in'),
            __("Log today's weight to keep your trend up to date."),
            route('weight.index', absolute: false),
        )];
    }

    /**
     * {@inheritDoc}
     */
    public function summary(array $reminders): Reminder
    {
        return $reminders[0];
    }
}
