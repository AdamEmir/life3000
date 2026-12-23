<?php

namespace App\Modules\Insights\Data;

use JsonSerializable;

/**
 * One day of the week in the weekly summary: what was eaten, or that nothing was logged.
 */
final readonly class SummaryDay implements JsonSerializable
{
    /**
     * @param  string  $date  Y-m-d
     * @param  string  $weekday  Short English day name (Mon … Sun)
     * @param  bool  $loggedFood  Whether any meal was logged that day
     * @param  int|null  $kcal  Calories eaten; null without food
     * @param  float|null  $proteinG  Protein in grams; null without food
     * @param  float|null  $carbsG  Carbohydrate in grams; null without food
     * @param  float|null  $fatG  Fat in grams; null without food
     * @param  int|null  $kcalPctOfTarget  Calories as a whole percent of the target; null without food or target
     */
    public function __construct(
        public string $date,
        public string $weekday,
        public bool $loggedFood,
        public ?int $kcal,
        public ?float $proteinG,
        public ?float $carbsG,
        public ?float $fatG,
        public ?int $kcalPctOfTarget,
    ) {}

    /**
     * The prompt shape: snake_case keys.
     *
     * @return array<string, string|bool|int|float|null>
     */
    public function jsonSerialize(): array
    {
        return [
            'date' => $this->date,
            'weekday' => $this->weekday,
            'logged_food' => $this->loggedFood,
            'kcal' => $this->kcal,
            'protein_g' => $this->proteinG,
            'carbs_g' => $this->carbsG,
            'fat_g' => $this->fatG,
            'kcal_pct_of_target' => $this->kcalPctOfTarget,
        ];
    }
}
