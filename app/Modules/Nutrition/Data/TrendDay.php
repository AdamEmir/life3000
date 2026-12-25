<?php

namespace App\Modules\Nutrition\Data;

/**
 * One day of the trends charts; a day without food has null values (a gap, never 0).
 */
final readonly class TrendDay
{
    /**
     * @param  string  $date  Y-m-d
     * @param  int|null  $kcal  Calories eaten; null when nothing was logged
     * @param  float|null  $proteinG  Protein in grams; null when nothing was logged
     */
    public function __construct(
        public string $date,
        public ?int $kcal,
        public ?float $proteinG,
    ) {}
}
