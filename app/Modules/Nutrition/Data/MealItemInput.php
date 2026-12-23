<?php

namespace App\Modules\Nutrition\Data;

use App\Modules\Llm\Data\FoodReasoning;

/**
 * One validated food of a submitted meal; kcal, macros and the other nutrients are totals for the quantity eaten.
 */
final readonly class MealItemInput
{
    /**
     * @param  string  $name  Food name, trimmed
     * @param  string  $quantity  Decimal string, e.g. "1.5"
     * @param  string|null  $unit  e.g. plate, cup, g
     * @param  int  $kcal  Calories
     * @param  string  $proteinG  Grams as a decimal string ("0" when left blank)
     * @param  string  $carbsG  Grams as a decimal string ("0" when left blank)
     * @param  string  $fatG  Grams as a decimal string ("0" when left blank)
     * @param  string|null  $sugarG  Total sugar in grams as a decimal string; null when not known
     * @param  string|null  $addedSugarG  Added sugar in grams as a decimal string; null when not known
     * @param  string|null  $fibreG  Fibre in grams as a decimal string; null when not known
     * @param  int|null  $sodiumMg  Sodium in milligrams; null when not known
     * @param  string|null  $aiConfidence  The model's confidence from 0 to 1 as a decimal string; null for manual foods
     * @param  FoodReasoning|null  $aiReasoning  The portion and per-number notes to keep with the food
     */
    public function __construct(
        public string $name,
        public string $quantity,
        public ?string $unit,
        public int $kcal,
        public string $proteinG,
        public string $carbsG,
        public string $fatG,
        public ?string $sugarG = null,
        public ?string $addedSugarG = null,
        public ?string $fibreG = null,
        public ?int $sodiumMg = null,
        public ?string $aiConfidence = null,
        public ?FoodReasoning $aiReasoning = null,
    ) {}
}
