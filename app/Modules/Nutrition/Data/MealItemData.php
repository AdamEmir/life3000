<?php

namespace App\Modules\Nutrition\Data;

use App\Modules\Llm\Data\FoodReasoning;
use App\Modules\Nutrition\Models\MealItem;

/**
 * One food of a meal, as shown on the food page; kcal and macros are totals for the quantity eaten.
 */
final readonly class MealItemData
{
    /**
     * @param  int  $id  Item id
     * @param  string  $name  Food name
     * @param  float  $quantity  How much was eaten
     * @param  string|null  $unit  e.g. plate, cup, g
     * @param  int  $kcal  Calories
     * @param  float  $proteinG  Protein in grams
     * @param  float  $carbsG  Carbohydrate in grams
     * @param  float  $fatG  Fat in grams
     * @param  float|null  $sugarG  Total sugar in grams; null when not known
     * @param  float|null  $addedSugarG  Added sugar in grams; null when not known
     * @param  float|null  $fibreG  Fibre in grams; null when not known
     * @param  int|null  $sodiumMg  Sodium in milligrams; null when not known
     * @param  float|null  $aiConfidence  The model's confidence from 0 to 1; null when not from an AI estimate
     * @param  FoodReasoning|null  $aiReasoning  The portion and per-number notes; null when there are none
     */
    public function __construct(
        public int $id,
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
        public ?float $aiConfidence,
        public ?FoodReasoning $aiReasoning,
    ) {}

    /**
     * Build from a stored item.
     */
    public static function fromItem(MealItem $item): self
    {
        return new self(
            $item->id,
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
            $item->ai_confidence === null ? null : (float) $item->ai_confidence,
            FoodReasoning::fromArray($item->ai_reasoning),
        );
    }
}
