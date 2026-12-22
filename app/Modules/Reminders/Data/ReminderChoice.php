<?php

namespace App\Modules\Reminders\Data;

/**
 * A user's effective setting for one reminder type.
 */
final readonly class ReminderChoice
{
    /**
     * @param  string|null  $time  'HH:MM' local time for nudges; null for events
     */
    public function __construct(
        public bool $enabled,
        public ?string $time,
    ) {}
}
