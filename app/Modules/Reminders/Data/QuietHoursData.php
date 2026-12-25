<?php

namespace App\Modules\Reminders\Data;

use App\Models\User;

/**
 * A user's quiet hours as shown in Settings: no reminders from `from` until `until` (local time).
 */
final readonly class QuietHoursData
{
    /**
     * @param  string|null  $from  'HH:MM' start, or null when quiet hours are off
     * @param  string|null  $until  'HH:MM' end, or null when quiet hours are off
     */
    public function __construct(
        public ?string $from,
        public ?string $until,
    ) {}

    /**
     * The saved quiet hours of a user, seconds dropped; both null when off.
     */
    public static function fromUser(User $user): self
    {
        return new self(
            $user->quiet_from === null ? null : substr($user->quiet_from, 0, 5),
            $user->quiet_until === null ? null : substr($user->quiet_until, 0, 5),
        );
    }
}
