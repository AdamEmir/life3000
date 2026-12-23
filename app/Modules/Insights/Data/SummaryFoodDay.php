<?php

namespace App\Modules\Insights\Data;

use App\Modules\Nutrition\Data\NutritionTotals;
use JsonSerializable;

/**
 * One day with food in the chat summary.
 */
final readonly class SummaryFoodDay implements JsonSerializable
{
    /**
     * @param  string  $date  Y-m-d
     * @param  int  $kcal  Calories eaten
     * @param  float  $proteinG  Protein in grams
     * @param  float  $carbsG  Carbohydrate in grams
     * @param  float  $fatG  Fat in grams
     */
    public function __construct(
        public string $date,
        public int $kcal,
        public float $proteinG,
        public float $carbsG,
        public float $fatG,
    ) {}

    /**
     * Build from the day's totals.
     */
    public static function fromTotals(string $date, NutritionTotals $totals): self
    {
        return new self($date, $totals->kcal, $totals->proteinG, $totals->carbsG, $totals->fatG);
    }

    /**
     * The prompt shape: snake_case keys.
     *
     * @return array{date: string, kcal: int, protein_g: float, carbs_g: float, fat_g: float}
     */
    public function jsonSerialize(): array
    {
        return [
            'date' => $this->date,
            'kcal' => $this->kcal,
            'protein_g' => $this->proteinG,
            'carbs_g' => $this->carbsG,
            'fat_g' => $this->fatG,
        ];
    }
}
