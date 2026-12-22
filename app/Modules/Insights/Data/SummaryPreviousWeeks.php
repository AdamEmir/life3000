<?php

namespace App\Modules\Insights\Data;

use JsonSerializable;

/**
 * Daily food averages over the four weeks before the summarised week, over the days with food only.
 */
final readonly class SummaryPreviousWeeks implements JsonSerializable
{
    /**
     * @param  int  $daysWithFood  Days in the four weeks with any meal logged
     * @param  int|null  $avgKcal  Mean calories, rounded; null without food
     * @param  float|null  $avgProteinG  Mean protein in grams, 1 decimal; null without food
     * @param  float|null  $avgCarbsG  Mean carbohydrate in grams, 1 decimal; null without food
     * @param  float|null  $avgFatG  Mean fat in grams, 1 decimal; null without food
     */
    public function __construct(
        public int $daysWithFood,
        public ?int $avgKcal,
        public ?float $avgProteinG,
        public ?float $avgCarbsG,
        public ?float $avgFatG,
    ) {}

    /**
     * The prompt shape: snake_case keys.
     *
     * @return array{days_with_food: int, avg_kcal: int|null, avg_protein_g: float|null, avg_carbs_g: float|null, avg_fat_g: float|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'days_with_food' => $this->daysWithFood,
            'avg_kcal' => $this->avgKcal,
            'avg_protein_g' => $this->avgProteinG,
            'avg_carbs_g' => $this->avgCarbsG,
            'avg_fat_g' => $this->avgFatG,
        ];
    }
}
