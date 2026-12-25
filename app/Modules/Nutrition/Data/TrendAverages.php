<?php

namespace App\Modules\Nutrition\Data;

/**
 * Averages per logged day over a trends range. Each extra is averaged over the logged days that know it.
 */
final readonly class TrendAverages
{
    /**
     * @param  int|null  $kcal  Average calories per logged day; null without a logged day
     * @param  float|null  $proteinG  Average protein, 1 decimal
     * @param  float|null  $addedSugarG  Average added sugar, 1 decimal; null when no day knows it
     * @param  int  $addedSugarDays  Logged days that know added sugar
     * @param  float|null  $fibreG  Average fibre, 1 decimal
     * @param  int  $fibreDays  Logged days that know fibre
     * @param  int|null  $sodiumMg  Average sodium in mg
     * @param  int  $sodiumDays  Logged days that know sodium
     * @param  int  $sodiumDaysOver  Days with sodium above the daily limit
     */
    public function __construct(
        public ?int $kcal,
        public ?float $proteinG,
        public ?float $addedSugarG,
        public int $addedSugarDays,
        public ?float $fibreG,
        public int $fibreDays,
        public ?int $sodiumMg,
        public int $sodiumDays,
        public int $sodiumDaysOver,
    ) {}
}
