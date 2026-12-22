<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use IntlDateFormatter;
use IntlDatePatternGenerator;

/**
 * Formats a day the way the pages show it, in the current app language.
 */
final class DisplayDate
{
    /**
     * A Y-m-d date as the pages show it in the current language ("Dec 1, 2026", "1 Dis 2026").
     *
     * Uses ICU's day, short month and year skeleton, the same as formatDate() in resources/js/lib/format.ts.
     */
    public static function format(string $ymd): string
    {
        $locale = app()->getLocale();
        $pattern = (new IntlDatePatternGenerator($locale))->getBestPattern('yMMMd');
        $formatter = $pattern === false
            ? new IntlDateFormatter($locale, IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE, 'UTC')
            : new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, $pattern);
        $formatted = $formatter->format(CarbonImmutable::parse($ymd, 'UTC'));

        return $formatted === false ? $ymd : $formatted;
    }
}
