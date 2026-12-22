<?php

namespace App\Modules\Insights\Data;

use JsonSerializable;

/**
 * The mean of one week's logged weights in the chat summary.
 */
final readonly class SummaryWeeklyWeight implements JsonSerializable
{
    /**
     * @param  string  $weekStart  Y-m-d of the Monday
     * @param  float  $avgKg  Mean weight in kg, 2 decimals
     */
    public function __construct(
        public string $weekStart,
        public float $avgKg,
    ) {}

    /**
     * The prompt shape: snake_case keys.
     *
     * @return array{week_start: string, avg_kg: float}
     */
    public function jsonSerialize(): array
    {
        return ['week_start' => $this->weekStart, 'avg_kg' => $this->avgKg];
    }
}
