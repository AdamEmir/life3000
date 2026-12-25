<?php

namespace App\Modules\Nutrition\Data;

use App\Modules\Nutrition\Models\MealItem;

/**
 * A food the user ate before; kcal and macros are totals for the quantity eaten.
 */
final readonly class PastFoodData
{
    /**
     * @param  string  $name  Food name
     * @param  float  $quantity  Amount eaten
     * @param  string|null  $unit  e.g. plate, cup, g
     * @param  int  $kcal  Calories for the quantity
     * @param  float  $proteinG  Protein in grams
     * @param  float  $carbsG  Carbohydrate in grams
     * @param  float  $fatG  Fat in grams
     * @param  float|null  $sugarG  Total sugar in grams; null when not known
     * @param  float|null  $addedSugarG  Added sugar in grams; null when not known
     * @param  float|null  $fibreG  Fibre in grams; null when not known
     * @param  int|null  $sodiumMg  Sodium in mg; null when not known
     */
    public function __construct(
        public string $name,
        public float $quantity,
        public ?string $unit,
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
     * Build from a logged meal item.
     */
    public static function fromItem(MealItem $item): self
    {
        return new self(
            $item->name,
            (float) $item->quantity,
            $item->unit,
            $item->kcal,
            (float) $item->protein_g,
            (float) $item->carbs_g,
            (float) $item->fat_g,
            $item->sugar_g === null ? null : (float) $item->sugar_g,
            $item->added_sugar_g === null ? null : (float) $item->added_sugar_g,
            $item->fibre_g === null ? null : (float) $item->fibre_g,
            $item->sodium_mg,
        );
    }
}
