<?php

namespace App\Modules\Insights\Enums;

/**
 * Where this week's insight is, for the card on Today: its own status (pending, ready, failed) or, without one, why
 * (UnwrittenWeek: upcoming, too_few_days).
 */
enum InsightTeaserStatus: string
{
    case Upcoming = 'upcoming';
    case TooFewDays = 'too_few_days';
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
}
