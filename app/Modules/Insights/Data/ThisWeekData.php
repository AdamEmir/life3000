<?php

namespace App\Modules\Insights\Data;

/**
 * The week the Insights page leads with: the user's last complete local week and its insight, if any.
 */
final readonly class ThisWeekData
{
    /**
     * @param  string  $periodStart  Y-m-d of the Monday the week starts on
     * @param  string  $periodEnd  Y-m-d of the Sunday it ends on
     * @param  InsightData|null  $insight  null when the week has no insight (yet, or too few logs)
     */
    public function __construct(
        public string $periodStart,
        public string $periodEnd,
        public ?InsightData $insight,
    ) {}
}
