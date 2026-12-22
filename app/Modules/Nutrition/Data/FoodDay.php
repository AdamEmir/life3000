<?php

namespace App\Modules\Nutrition\Data;

/**
 * A user's food on one day: the meals and how they add up against the targets.
 */
final readonly class FoodDay
{
    /**
     * @param  list<MealData>  $meals  Breakfast, lunch, dinner, snack; then in the order they were logged
     * @param  DayProgress  $day  The day's totals against the targets
     */
    public function __construct(
        public array $meals,
        public DayProgress $day,
    ) {}
}
