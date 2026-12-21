<?php

namespace App\Modules\Profile\Data;

/**
 * Daily calorie and macro targets.
 */
final readonly class DailyTargets
{
    /**
     * @param  int  $kcal  Calories per day, rounded to 10
     * @param  int  $proteinG  Protein in grams
     * @param  int  $carbsG  Carbohydrate in grams
     * @param  int  $fatG  Fat in grams
     */
    public function __construct(
        public int $kcal,
        public int $proteinG,
        public int $carbsG,
        public int $fatG,
    ) {}
}
