<?php

namespace App\Modules\Nutrition\Data;

/**
 * Calories and macros added up over some food: a meal, a day, or a remainder.
 */
final readonly class NutritionTotals
{
    /**
     * @param  int  $kcal  Calories (negative in a remainder when over the target)
     * @param  float  $proteinG  Protein in grams, 1 decimal
     * @param  float  $carbsG  Carbohydrate in grams, 1 decimal
     * @param  float  $fatG  Fat in grams, 1 decimal
     */
    public function __construct(
        public int $kcal,
        public float $proteinG,
        public float $carbsG,
        public float $fatG,
    ) {}

    /**
     * Nothing eaten.
     */
    public static function zero(): self
    {
        return new self(0, 0.0, 0.0, 0.0);
    }
}
