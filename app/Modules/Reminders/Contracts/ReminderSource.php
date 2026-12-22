<?php

namespace App\Modules\Reminders\Contracts;

use App\Models\User;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use Carbon\CarbonImmutable;

/**
 * One reminder type: finds what is due for a user. A new type is one class implementing this plus one line in
 * config/reminders.php; the engine handles windows, preferences and send-once.
 */
interface ReminderSource
{
    /**
     * Stable key matching /^[a-z][a-z0-9_]{1,39}$/, stored in reminder_preferences and sent_reminders.
     */
    public function type(): string;

    /**
     * Whether this is a dated event (daytime window) or a daily nudge (the user's chosen time).
     */
    public function kind(): ReminderKind;

    /**
     * Translated name for Settings.
     */
    public function label(): string;

    /**
     * Translated one-line explanation for Settings.
     */
    public function description(): string;

    /**
     * Whether the reminder is on before the user chooses.
     */
    public function defaultEnabled(): bool;

    /**
     * 'HH:MM' on a quarter hour for nudges; null for events.
     */
    public function defaultTime(): ?string;

    /**
     * Everything due now that this source would remind the user of. Called inside the user's locale.
     *
     * @return list<Reminder>
     */
    public function due(User $user, CarbonImmutable $localNow): array;

    /**
     * One push that stands for several newly claimed reminders.
     *
     * @param  list<Reminder>  $reminders  At least two
     */
    public function summary(array $reminders): Reminder;
}
