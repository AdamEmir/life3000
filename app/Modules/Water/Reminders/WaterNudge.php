<?php

namespace App\Modules\Water\Reminders;

use App\Models\User;
use App\Modules\Reminders\Contracts\ReminderSource;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Water\Services\WaterDiary;
use Carbon\CarbonImmutable;

/**
 * An afternoon nudge to drink water, only when the user is under half their daily goal.
 */
class WaterNudge implements ReminderSource
{
    public function __construct(private readonly WaterDiary $diary) {}

    /**
     * {@inheritDoc}
     */
    public function type(): string
    {
        return 'water';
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
        return __('Water reminder');
    }

    /**
     * {@inheritDoc}
     */
    public function description(): string
    {
        return __("An afternoon nudge to drink water, only when you're under half your daily goal.");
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
        return '15:00';
    }

    /**
     * {@inheritDoc}
     */
    public function due(User $user, CarbonImmutable $localNow): array
    {
        $day = $this->diary->forDay($user, $localNow);

        if ($day->ml * 2 >= $day->goal->ml) {
            return [];
        }

        return [new Reminder(
            'water',
            $localNow->toDateString(),
            __('Time for some water'),
            __("You're behind on water today — have a glass."),
            route('dashboard', absolute: false),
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
