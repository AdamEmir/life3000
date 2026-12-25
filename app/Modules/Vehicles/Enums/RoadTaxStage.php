<?php

namespace App\Modules\Vehicles\Enums;

/**
 * Which road tax reminder a car is at, from the days left to its expiry date. Each stage is sent once per date.
 */
enum RoadTaxStage: string
{
    case D30 = 'd30';
    case D7 = 'd7';
    case D0 = 'd0';
    case Expired = 'expired';

    /**
     * The stage for the days left (negative once expired): 30 to 8 is D30, 7 to 1 is D7, 0 is D0, -1 to -30 is
     * Expired, anything else has no reminder.
     */
    public static function forDaysLeft(int $days): ?self
    {
        return match (true) {
            $days > 30 || $days < -30 => null,
            $days > 7 => self::D30,
            $days > 0 => self::D7,
            $days === 0 => self::D0,
            default => self::Expired,
        };
    }
}
