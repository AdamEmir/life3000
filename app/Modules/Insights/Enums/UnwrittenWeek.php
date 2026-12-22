<?php

namespace App\Modules\Insights\Enums;

/**
 * Why a week has no insight: it is not written yet (before Monday's insights.generate_from or the next hourly run),
 * or it has too few logged days to ever get one.
 */
enum UnwrittenWeek: string
{
    case Upcoming = 'upcoming';
    case TooFewDays = 'too_few_days';
}
