<?php

namespace App\Modules\Insights\Data;

use App\Modules\Insights\Enums\UnwrittenWeek;

/**
 * The week the Insights page leads with: the user's last complete local week and its insight, if any.
 */
final readonly class ThisWeekData
{
    /**
     * @param  string  $periodStart  Y-m-d of the Monday the week starts on
     * @param  string  $periodEnd  Y-m-d of the Sunday it ends on
     * @param  InsightData|null  $insight  null when the week has no insight (yet, or too few logs)
     * @param  UnwrittenWeek|null  $status  why the week has no insight (upcoming or too_few_days, sent as its value);
     *                                      null when it has one
     * @param  int  $minLoggedDays  the fewest logged days a week needs for an insight (insights.min_logged_days)
     */
    public function __construct(
        public string $periodStart,
        public string $periodEnd,
        public ?InsightData $insight,
        public ?UnwrittenWeek $status,
        public int $minLoggedDays,
    ) {}
}
