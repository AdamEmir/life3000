<?php

namespace App\Modules\Nutrition\Data;

use App\Modules\Nutrition\Models\Meal;

/**
 * One meal with its foods and totals, as shown on the food page.
 */
final readonly class MealData
{
    /**
     * @param  int  $id  Meal id (for edit and delete)
     * @param  string  $eatenOn  Y-m-d
     * @param  string  $mealType  breakfast, lunch, dinner or snack
     * @param  string  $source  manual, text_ai or photo_ai
     * @param  string|null  $notes  Free text
     * @param  bool  $hasPhoto  Whether the meal has a photo (served by food.meals.photo)
     * @param  list<MealItemData>  $items  The foods, in the order they were added
     * @param  NutritionTotals  $totals  The foods added up
     */
    public function __construct(
        public int $id,
        public string $eatenOn,
        public string $mealType,
        public string $source,
        public ?string $notes,
        public bool $hasPhoto,
        public array $items,
        public NutritionTotals $totals,
    ) {}

    /**
     * Build from a meal with its items loaded and the items' totals (DailyTotals::sum).
     */
    public static function fromMeal(Meal $meal, NutritionTotals $totals): self
    {
        return new self(
            $meal->id,
            $meal->eaten_on->toDateString(),
            $meal->meal_type->value,
            $meal->source->value,
            $meal->notes,
            $meal->photo_path !== null,
            array_values(array_map(MealItemData::fromItem(...), $meal->items->all())),
            $totals,
        );
    }
}
