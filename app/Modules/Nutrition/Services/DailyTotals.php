<?php

namespace App\Modules\Nutrition\Services;

use App\Modules\Nutrition\Data\DayProgress;
use App\Modules\Nutrition\Data\NutritionTotals;
use App\Modules\Profile\Data\DailyTargets;

/**
 * Adds up a day's food and compares it with the daily targets.
 */
class DailyTotals
{
    /**
     * Add totals together. Grams are added as whole tenths so no float drift builds up.
     *
     * @param  iterable<NutritionTotals>  $parts
     */
    public function sum(iterable $parts): NutritionTotals
    {
        $kcal = 0;
        $protein = 0;
        $carbs = 0;
        $fat = 0;
        $sugar = $added = $fibre = $sodium = null;
        $foods = 0;
        $known = 0;

        foreach ($parts as $part) {
            $foods += $part->foodCount;
            $known += $part->extrasKnown;
            $sugar = $this->addTenths($sugar, $part->sugarG);
            $added = $this->addTenths($added, $part->addedSugarG);
            $fibre = $this->addTenths($fibre, $part->fibreG);
            $sodium = $part->sodiumMg === null ? $sodium : ($sodium ?? 0) + $part->sodiumMg;

            $kcal += $part->kcal;
            $protein += $this->tenths($part->proteinG);
            $carbs += $this->tenths($part->carbsG);
            $fat += $this->tenths($part->fatG);
        }

        return new NutritionTotals(
            $kcal,
            $protein / 10,
            $carbs / 10,
            $fat / 10,
            $sugar === null ? null : $sugar / 10,
            $added === null ? null : $added / 10,
            $fibre === null ? null : $fibre / 10,
            $sodium,
            $foods,
            $known,
        );
    }

    /**
     * Compare what was eaten with the targets.
     *
     * @param  NutritionTotals  $eaten  The day's totals
     * @param  DailyTargets|null  $targets  Null when the profile is incomplete
     */
    public function progress(NutritionTotals $eaten, ?DailyTargets $targets): DayProgress
    {
        if ($targets === null) {
            return new DayProgress($eaten, null, null, null);
        }

        $remaining = new NutritionTotals(
            $targets->kcal - $eaten->kcal,
            ($targets->proteinG * 10 - $this->tenths($eaten->proteinG)) / 10,
            ($targets->carbsG * 10 - $this->tenths($eaten->carbsG)) / 10,
            ($targets->fatG * 10 - $this->tenths($eaten->fatG)) / 10,
        );

        $percent = $targets->kcal > 0 ? (int) round($eaten->kcal / $targets->kcal * 100) : null;

        return new DayProgress($eaten, $targets, $remaining, $percent);
    }

    /**
     * Add grams (as tenths) to a running total that stays null until something known is added.
     */
    private function addTenths(?int $total, ?float $grams): ?int
    {
        return $grams === null ? $total : ($total ?? 0) + $this->tenths($grams);
    }

    private function tenths(float $grams): int
    {
        return (int) round($grams * 10);
    }
}
