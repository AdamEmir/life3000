<?php

namespace App\Modules\Weight\Enums;

use Carbon\CarbonImmutable;

/**
 * Chart range choices on the weight page.
 */
enum WeightRange: string
{
    case OneMonth = '1m';
    case ThreeMonths = '3m';
    case OneYear = '1y';
    case All = 'all';

    /**
     * First day included in the range, or null for no lower bound.
     */
    public function since(CarbonImmutable $today): ?CarbonImmutable
    {
        return match ($this) {
            self::OneMonth => $today->subMonthNoOverflow(),
            self::ThreeMonths => $today->subMonthsNoOverflow(3),
            self::OneYear => $today->subYearNoOverflow(),
            self::All => null,
        };
    }
}
