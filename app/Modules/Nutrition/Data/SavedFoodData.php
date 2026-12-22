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
        );
    }
}
