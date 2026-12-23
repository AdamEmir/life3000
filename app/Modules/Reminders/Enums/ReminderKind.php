<?php

namespace App\Modules\Reminders\Enums;

/**
 * Whether a reminder is about a dated event or a daily nudge.
 */
enum ReminderKind: string
{
    case Event = 'event';
    case Nudge = 'nudge';

    /**
     * Seconds a push service should keep an undelivered message of this kind.
     */
    public function ttl(): int
    {
        return (int) config("reminders.ttl.{$this->value}");
    }
}
