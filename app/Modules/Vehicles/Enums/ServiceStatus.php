<?php

namespace App\Modules\Vehicles\Enums;

/**
 * How close a tracked service is to being due.
 */
enum ServiceStatus: string
{
    case Overdue = 'overdue';
    case DueSoon = 'due_soon';
    case Ok = 'ok';
    case Unknown = 'unknown';

    /**
     * Sort order by urgency: lower is more urgent; Unknown (no record yet) sorts last.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Overdue => 0,
            self::DueSoon => 1,
            self::Ok => 2,
            self::Unknown => 3,
        };
    }
}
