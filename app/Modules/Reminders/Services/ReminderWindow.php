<?php

namespace App\Modules\Reminders\Services;

use App\Models\User;
use App\Modules\Reminders\Enums\ReminderKind;
use Carbon\CarbonImmutable;

/**
 * When in the user's local day a reminder may be sent: never in the user's quiet hours, and nudges only from the
 * chosen time for a number of minutes (never past midnight).
 */
final readonly class ReminderWindow
{
    /**
     * @param  int  $nudgeMinutes  Minutes after a nudge's time during which it may still be sent
     * @param  string|null  $quietFrom  'HH:MM' or 'HH:MM:SS', inclusive (null with $quietUntil null = no quiet hours)
     * @param  string|null  $quietUntil  'HH:MM' or 'HH:MM:SS', exclusive; earlier than $quietFrom means across midnight
     */
    public function __construct(
        public int $nudgeMinutes,
        public ?string $quietFrom = null,
        public ?string $quietUntil = null,
    ) {}

    /**
     * The window for a user: their quiet hours and config('reminders.nudge_window_minutes').
     */
    public static function forUser(User $user): self
    {
        return new self(
            (int) config('reminders.nudge_window_minutes'),
            $user->quiet_from,
            $user->quiet_until,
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
        if ($this->isQuiet($localNow)) {
            return false;
        }

        if ($kind === ReminderKind::Event) {
            return true;
        }

        if ($time === null) {
            return false;
        }

        $minute = $localNow->hour * 60 + $localNow->minute;
        $start = self::minutes($time);

        return $start <= $minute && $minute < min($start + $this->nudgeMinutes, 1440);
    }

    /**
     * Whether this local moment falls inside quiet hours (start inclusive, end exclusive, across midnight when the
     * end is earlier than the start).
     */
    public function isQuiet(CarbonImmutable $localNow): bool
    {
        if ($this->quietFrom === null || $this->quietUntil === null) {
            return false;
        }

        $minute = $localNow->hour * 60 + $localNow->minute;
        $from = self::minutes($this->quietFrom);
        $until = self::minutes($this->quietUntil);

        return $from < $until
            ? $from <= $minute && $minute < $until
            : $minute >= $from || $minute < $until;
    }

    /**
     * Minutes from the start to the end of a quiet span, going forward across midnight when needed.
     *
     * @param  string  $from  'HH:MM' or 'HH:MM:SS'
     * @param  string  $until  'HH:MM' or 'HH:MM:SS'
     */
    public static function span(string $from, string $until): int
    {
        return (self::minutes($until) - self::minutes($from) + 1440) % 1440;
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
