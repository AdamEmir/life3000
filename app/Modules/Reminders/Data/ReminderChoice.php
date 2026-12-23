<?php

namespace App\Modules\Reminders\Data;

/**
 * A user's setting for one reminder type: the effective one (ReminderPreferences::resolve) or one to save.
 */
final readonly class ReminderChoice
{
    /**
     * @param  bool  $enabled  Whether reminders of this type are sent
     * @param  string|null  $time  'HH:MM' local time for nudges; null for events (never stored for them)
     */
    public function __construct(
        public bool $enabled,
        public ?string $time,
    ) {}
}
