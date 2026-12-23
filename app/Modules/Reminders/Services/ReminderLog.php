<?php

namespace App\Modules\Reminders\Services;

use App\Models\User;
use App\Modules\Reminders\Models\SentReminder;
use Carbon\CarbonImmutable;

/**
 * The send-once log. A claim is a single INSERT ... ON CONFLICT DO NOTHING on the sent_reminders_once key, so two
 * overlapping runs can never both win; never check-then-insert.
 */
class ReminderLog
{
    /**
     * Claim a reminder for sending.
     *
     * @return bool True when this call inserted the row (send it); false when it was already claimed
     */
    public function claim(User $user, string $type, string $subject, string $dueKey): bool
    {
        return SentReminder::query()->insertOrIgnore([
            'user_id' => $user->id,
            'type' => $type,
            'subject' => $subject,
            'due_key' => $dueKey,
            'created_at' => CarbonImmutable::now(),
        ]) === 1;
    }
}
