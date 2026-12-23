<?php

namespace App\Modules\Nutrition\Data;

/**
 * A distinct food from the user's history, with the numbers of its latest use.
 */
final readonly class HistoryFoodData
{
    /**
     * @param  PastFoodData  $food  The food as last logged
     * @param  int  $uses  How many times the user has logged this name
     */
    public function __construct(
        public PastFoodData $food,
        public int $uses,
    ) {}
}
