<?php

namespace App\Modules\Profile\Services;

use App\Modules\Profile\Data\BodyStats;
use App\Modules\Profile\Data\DailyTargets;
use App\Modules\Profile\Enums\Sex;

/**
 * Daily calorie and macro targets from body stats (Mifflin-St Jeor).
 */
class TargetCalculator
{
    /**
     * Calculate the targets.
     *
     * Calories are BMR x activity plus the goal adjustment, floored at 1500 (men) / 1200 (women) after the
     * adjustment, rounded to 10. Protein is 1.8 g/kg, fat 25% of calories, carbs the remainder (never negative).
     */
    public function calculate(BodyStats $s): DailyTargets
    {
        $isMale = $s->sex === Sex::Male;
        $bmr = 10 * $s->weightKg + 6.25 * $s->heightCm - 5 * $s->ageYears + ($isMale ? 5 : -161);
        $kcal = (int) (round(max($bmr * $s->activity->multiplier() + $s->goal->kcalAdjustment(), $isMale ? 1500 : 1200) / 10) * 10);

        $protein = (int) round(1.8 * $s->weightKg);
        $fat = (int) round($kcal * 0.25 / 9);
        $carbs = max(0, (int) round(($kcal - $protein * 4 - $fat * 9) / 4));

        return new DailyTargets($kcal, $protein, $carbs, $fat);
    }
}
