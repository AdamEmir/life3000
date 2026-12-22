<?php

namespace App\Modules\Insights\Data;

/**
 * The weekly insight card on the Today page.
 */
final readonly class InsightTeaserData
{
    /**
     * @param  string  $status  none (no insight for the week), pending, ready or failed
     * @param  string|null  $headline  null unless ready
     * @param  string  $periodStart  Y-m-d of the Monday the week starts on
     */
    public function __construct(
        public string $status,
        public ?string $headline,
        public string $periodStart,
    ) {}
}
