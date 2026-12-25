<?php

namespace App\Modules\Insights\Data;

use JsonSerializable;

/**
 * One measured body site in the weekly summary: the latest value and how it moved over four weeks.
 */
final readonly class SummarySite implements JsonSerializable
{
    /**
     * @param  string  $site  MeasurementSite value (waist, hip, chest, arm, neck, thigh)
     * @param  float  $latestCm  Newest value up to the week's end
     * @param  float|null  $changeOver4WeeksCm  Latest minus the newest value dated four weeks before the week's end or earlier, 1 decimal; null without one
     */
    public function __construct(
        public string $site,
        public float $latestCm,
        public ?float $changeOver4WeeksCm,
    ) {}

    /**
     * The prompt shape: snake_case keys.
     *
     * @return array{site: string, latest_cm: float, change_over_4_weeks_cm: float|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'site' => $this->site,
            'latest_cm' => $this->latestCm,
            'change_over_4_weeks_cm' => $this->changeOver4WeeksCm,
        ];
    }
}
