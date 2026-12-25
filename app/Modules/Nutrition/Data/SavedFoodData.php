<?php

namespace App\Modules\Nutrition\Data;

use App\Modules\Nutrition\Models\SavedFood;

/**
 * A saved food ("My foods"), with kcal and macros for one serving.
 */
final readonly class SavedFoodData
{
    /**
     * @param  int  $id  Saved food id
     * @param  string  $name  Food name
     * @param  float  $servingQuantity  Size of one serving
     * @param  string|null  $servingUnit  e.g. plate, cup, g
     * @param  int  $kcal  Calories per serving
     * @param  float  $proteinG  Protein in grams per serving
     * @param  float  $carbsG  Carbohydrate in grams per serving
     * @param  float  $fatG  Fat in grams per serving
     * @param  float|null  $sugarG  Total sugar in grams per serving; null when not known
     * @param  float|null  $addedSugarG  Added sugar in grams per serving; null when not known
     * @param  float|null  $fibreG  Fibre in grams per serving; null when not known
     * @param  int|null  $sodiumMg  Sodium in mg per serving; null when not known
     */
    public function __construct(
        public int $id,
        public string $name,
        public float $servingQuantity,
        public ?string $servingUnit,
        public int $kcal,
        public float $proteinG,
        public float $carbsG,
        public float $fatG,
        public ?float $sugarG,
        public ?float $addedSugarG,
        public ?float $fibreG,
        public ?int $sodiumMg,
    ) {}

    /**
     * Build from a stored saved food.
     */
    public static function fromFood(SavedFood $food): self
    {
        return new self(
            $food->id,
            $food->name,
            (float) $food->serving_quantity,
            $food->serving_unit,
            $food->kcal,
            (float) $food->protein_g,
            (float) $food->carbs_g,
            (float) $food->fat_g,
            $food->sugar_g === null ? null : (float) $food->sugar_g,
            $food->added_sugar_g === null ? null : (float) $food->added_sugar_g,
            $food->fibre_g === null ? null : (float) $food->fibre_g,
            $food->sodium_mg,
        );
    }
}
