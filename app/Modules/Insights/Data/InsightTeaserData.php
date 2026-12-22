<?php

namespace App\Modules\Insights\Data;

/**
 * The weekly insight card on the Today page.
 */
final readonly class InsightTeaserData
{
    /**
     * @param  string  $status  upcoming (no insight yet, the week has enough logged days), too_few_days (no insight:
     *                          fewer than insights.min_logged_days logged days), pending, ready or failed
     * @param  string|null  $headline  null unless ready
     * @param  string  $periodStart  Y-m-d of the Monday the week starts on
     */
    public function __construct(
        public string $status,
        public ?string $headline,
        public string $periodStart,
    ) {}
}
