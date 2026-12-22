<?php

namespace App\Modules\Nutrition\Data;

use App\Modules\Nutrition\Models\MealItem;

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

    /**
     * What one food adds (its kcal and macros are already totals for the quantity eaten).
     */
    public static function fromItem(MealItem $item): self
    {
        return new self($item->kcal, (float) $item->protein_g, (float) $item->carbs_g, (float) $item->fat_g);
    }
}
