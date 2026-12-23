<?php

namespace App\Modules\Insights\Data;

use JsonSerializable;

/**
 * The weight part of the weekly summary: the week's weigh-ins and how the 7-day average moved.
 */
final readonly class SummaryWeight implements JsonSerializable
{
    /**
     * @param  list<SummaryWeighIn>  $entries  Weights logged in the week, oldest first
     * @param  float|null  $latestKg  Last weight up to the week's end (within 5 weeks); null without any
     * @param  float|null  $changeOverWeekKg  7-day average at the week's end minus the one a week earlier, 2 decimals
     * @param  float|null  $changeOver4WeeksKg  The same against four weeks earlier, 2 decimals
     * @param  float|null  $goalKg  The profile's goal weight; null when not set
     */
    public function __construct(
        public array $entries,
        public ?float $latestKg,
        public ?float $changeOverWeekKg,
        public ?float $changeOver4WeeksKg,
        public ?float $goalKg,
    ) {}

    /**
     * The prompt shape: snake_case keys.
     *
     * @return array{entries: list<SummaryWeighIn>, latest_kg: float|null, change_over_week_kg: float|null, change_over_4_weeks_kg: float|null, goal_kg: float|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'entries' => $this->entries,
            'latest_kg' => $this->latestKg,
            'change_over_week_kg' => $this->changeOverWeekKg,
            'change_over_4_weeks_kg' => $this->changeOver4WeeksKg,
            'goal_kg' => $this->goalKg,
        ];
    }
}
