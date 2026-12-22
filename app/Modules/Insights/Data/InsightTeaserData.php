<?php

namespace App\Modules\Insights\Data;

use App\Modules\Insights\Enums\InsightTeaserStatus;

/**
 * The weekly insight card on the Today page.
 */
final readonly class InsightTeaserData
{
    /**
     * @param  InsightTeaserStatus  $status  upcoming, too_few_days, pending, ready or failed (sent as its value)
     * @param  string|null  $headline  null unless ready
     * @param  string  $periodStart  Y-m-d of the Monday the week starts on
     * @param  int  $minLoggedDays  the fewest logged days a week needs for an insight (insights.min_logged_days)
     */
    public function __construct(
        public InsightTeaserStatus $status,
        public ?string $headline,
        public string $periodStart,
        public int $minLoggedDays,
    ) {}
}
