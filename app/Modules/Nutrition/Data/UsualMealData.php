<?php

namespace App\Modules\Nutrition\Data;

/**
 * A meal the user eats again and again: the same foods, as last logged.
 */
final readonly class UsualMealData
{
    /**
     * @param  list<PastFoodData>  $foods  Foods of the latest such meal, in item order
     * @param  int  $kcal  Total calories of those foods
     * @param  int  $times  How many meals of this type had these foods in the window
     */
    public function __construct(
        public array $foods,
        public int $kcal,
        public int $times,
    ) {}
}
