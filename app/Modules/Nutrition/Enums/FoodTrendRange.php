<?php

namespace App\Modules\Nutrition\Enums;

use Carbon\CarbonImmutable;

/**
 * Range choices on the food trends page.
 */
enum FoodTrendRange: string
{
    case SevenDays = '7d';
    case ThirtyDays = '30d';
    case NinetyDays = '90d';

    /**
     * How many days the range covers, today included.
     */
    public function days(): int
    {
        return match ($this) {
            self::SevenDays => 7,
            self::ThirtyDays => 30,
            self::NinetyDays => 90,
        };
    }

    /**
     * First day of the range when it ends on $today.
     */
    public function since(CarbonImmutable $today): CarbonImmutable
    {
        return $today->subDays($this->days() - 1);
    }
}
