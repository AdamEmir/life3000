<?php

namespace App\Modules\Insights\Enums;

/**
 * The outcome of claiming a user's week: this call queued it, an insight of that week already exists, or the week
 * has too few logged days to be worth writing.
 */
enum InsightClaim: string
{
    case Queued = 'queued';
    case Exists = 'exists';
    case TooFewDays = 'too_few_days';
}
