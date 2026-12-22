<?php

namespace App\Modules\Reminders\Data;

/**
 * One reminder type with the user's effective choice, as shown in Settings.
 */
final readonly class ReminderPreferenceData
{
    /**
     * @param  string  $kind  'event' or 'nudge'
     * @param  string|null  $time  'HH:MM' for nudges; null for events
     */
    public function __construct(
        public string $type,
        public string $label,
        public string $description,
        public string $kind,
        public bool $enabled,
        public ?string $time,
    ) {}
}
