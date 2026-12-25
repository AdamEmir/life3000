<?php

namespace App\Modules\Nutrition\Data;

/**
 * The daily limits for the extra nutrients.
 */
final readonly class NutrientLimitsData
{
    /**
     * @param  int  $addedSugarMaxG  Most added sugar to eat in a day, in grams
     * @param  int  $fibreMinG  Least fibre to eat in a day, in grams
     * @param  int  $sodiumMaxMg  Most sodium to eat in a day, in milligrams
     */
    public function __construct(
        public int $addedSugarMaxG,
        public int $fibreMinG,
        public int $sodiumMaxMg,
    ) {}
}
