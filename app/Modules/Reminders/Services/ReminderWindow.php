<?php

namespace App\Modules\Reminders\Services;

use App\Modules\Reminders\Enums\ReminderKind;
use Carbon\CarbonImmutable;

/**
 * When in the user's local day a reminder may be sent: events in a daytime window, nudges from the chosen time for
 * a number of minutes (never past midnight).
 */
final readonly class ReminderWindow
{
    /**
     * @param  string  $eventFrom  'HH:MM', inclusive
     * @param  string  $eventUntil  'HH:MM', exclusive
     */
    public function __construct(
        public string $eventFrom,
        public string $eventUntil,
        public int $nudgeMinutes,
    ) {}

    /**
     * The window from config('reminders.event_window') and config('reminders.nudge_window_minutes').
     */
    public static function fromConfig(): self
    {
        return new self(
            (string) config('reminders.event_window.from'),
            (string) config('reminders.event_window.until'),
            (int) config('reminders.nudge_window_minutes'),
        );
    }

    /**
     * Whether a reminder of this kind may go out at this local moment.
     *
     * @param  CarbonImmutable  $localNow  Now in the user's time zone
     * @param  string|null  $time  The nudge's 'HH:MM' local time (ignored for events)
     */
    public function isOpen(ReminderKind $kind, CarbonImmutable $localNow, ?string $time): bool
    {
        $minute = $localNow->hour * 60 + $localNow->minute;

        if ($kind === ReminderKind::Event) {
            return self::minutes($this->eventFrom) <= $minute && $minute < self::minutes($this->eventUntil);
        }

        if ($time === null) {
            return false;
        }

        $start = self::minutes($time);

        return $start <= $minute && $minute < min($start + $this->nudgeMinutes, 1440);
    }

    /**
     * Minutes since midnight of an 'HH:MM' (or 'HH:MM:SS') time.
     */
    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $time) + [1 => '0']);

        return $hours * 60 + $minutes;
    }
}
