<?php

namespace App\Modules\Nutrition\Services;

use App\Models\User;
use App\Modules\Nutrition\Data\FoodDay;
use App\Modules\Nutrition\Data\MealData;
use App\Modules\Nutrition\Data\NutritionTotals;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Profile\Data\DailyTargets;
use Carbon\CarbonImmutable;

/**
 * Reads a user's food for one day.
 */
class FoodDiary
{
    public function __construct(private DailyTotals $totals) {}

    /**
     * The user's meals on $day with their foods, breakfast to snack (then in the order logged), and the day's
     * totals against the targets of the user's body profile (no targets without a profile).
     */
    public function forDay(User $user, CarbonImmutable $day): FoodDay
    {
        $meals = array_values($user->meals()->with('items')->where('eaten_on', $day->toDateString())->get()
            ->sortBy([
                fn (Meal $a, Meal $b) => $a->meal_type->rank() <=> $b->meal_type->rank(),
                fn (Meal $a, Meal $b) => $a->id <=> $b->id,
            ])
            ->map(fn (Meal $meal) => MealData::fromMeal(
                $meal,
                $this->totals->sum($meal->items->map(NutritionTotals::fromItem(...))),
            ))
            ->all());

        return new FoodDay(
            $meals,
            $this->totals->progress(
                $this->totals->sum(array_map(fn (MealData $m) => $m->totals, $meals)),
                DailyTargets::fromProfile($user->profile),
            ),
        );
    }
}
