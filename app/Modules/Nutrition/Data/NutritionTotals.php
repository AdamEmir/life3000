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
     * @param  float|null  $sugarG  Total sugar in grams; null when no food adding to this knows it
     * @param  float|null  $addedSugarG  Added sugar in grams; null when unknown
     * @param  float|null  $fibreG  Fibre in grams; null when unknown
     * @param  int|null  $sodiumMg  Sodium in milligrams; null when unknown
     * @param  int  $foodCount  How many foods were added up
     * @param  int  $extrasKnown  How many of those foods know at least one of the four extras
     */
    public function __construct(
        public int $kcal,
        public float $proteinG,
        public float $carbsG,
        public float $fatG,
        public ?float $sugarG = null,
        public ?float $addedSugarG = null,
        public ?float $fibreG = null,
        public ?int $sodiumMg = null,
        public int $foodCount = 0,
        public int $extrasKnown = 0,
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
        $sugar = $item->sugar_g === null ? null : (float) $item->sugar_g;
        $added = $item->added_sugar_g === null ? null : (float) $item->added_sugar_g;
        $fibre = $item->fibre_g === null ? null : (float) $item->fibre_g;
        $known = $sugar !== null || $added !== null || $fibre !== null || $item->sodium_mg !== null;

        return new self(
            $item->kcal,
            (float) $item->protein_g,
            (float) $item->carbs_g,
            (float) $item->fat_g,
            $sugar,
            $added,
            $fibre,
            $item->sodium_mg,
            1,
            $known ? 1 : 0,
        );
    }
}
