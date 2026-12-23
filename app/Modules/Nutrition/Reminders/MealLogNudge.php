<?php

namespace App\Modules\Nutrition\Reminders;

use App\Models\User;
use App\Modules\Reminders\Contracts\ReminderSource;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use Carbon\CarbonImmutable;

/**
 * A daily nudge to log food, only on days with no meal logged yet.
 */
class MealLogNudge implements ReminderSource
{
    /**
     * {@inheritDoc}
     */
    public function type(): string
    {
        return 'meal_log';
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
        return __('Food log reminder');
    }

    /**
     * {@inheritDoc}
     */
    public function description(): string
    {
        return __('A daily nudge to log what you ate, only on days with nothing logged yet.');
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
        return '20:00';
    }

    /**
     * {@inheritDoc}
     */
    public function due(User $user, CarbonImmutable $localNow): array
    {
        $today = $localNow->toDateString();

        if ($user->meals()->where('eaten_on', $today)->exists()) {
            return [];
        }

        return [new Reminder(
            'meal_log',
            $today,
            __("Log today's food"),
            __('Nothing is logged for today yet. Add your meals in a few taps.'),
            route('food.index', absolute: false),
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
