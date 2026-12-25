<?php

namespace App\Modules\Vehicles\Enums;

use Carbon\CarbonInterface;

/**
 * Where a car's road tax stands against the user's today.
 */
enum RoadTaxStatus: string
{
    case NotSet = 'not_set';
    case Valid = 'valid';
    case ExpiringSoon = 'expiring_soon';
    case Expired = 'expired';

    /**
     * Valid with more than 30 days left, expiring soon with 0 to 30 days left, expired once the date has passed.
     */
    public static function of(?CarbonInterface $expiresOn, CarbonInterface $today): self
    {
        if ($expiresOn === null) {
            return self::NotSet;
        }

        $days = self::daysLeft($expiresOn, $today);

        return match (true) {
            $days < 0 => self::Expired,
            $days <= 30 => self::ExpiringSoon,
            default => self::Valid,
        };
    }

    /**
     * Whole calendar days from the user's today to the expiry date (negative once it has passed). The date is read as
     * a day in the user's own time zone, so a UTC-midnight date column never shifts the count by one.
     */
    public static function daysLeft(CarbonInterface $expiresOn, CarbonInterface $today): int
    {
        return (int) $today->startOfDay()->diffInDays($expiresOn->shiftTimezone($today->getTimezone())->startOfDay(), false);
    }
}
