<?php

namespace App\Modules\Nutrition\Services;

use App\Models\User;
use App\Modules\Nutrition\Data\FoodDay;
use App\Modules\Nutrition\Data\MealData;
use App\Modules\Nutrition\Data\NutritionTotals;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Profile\Data\DailyTargets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reads a user's food for a day or a range of days.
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

    /**
     * Totals of each day with at least one food in $from … $to (inclusive), in one grouped query, oldest first.
     * Days without food are left out; grams are rounded to 1 decimal.
     *
     * @return array<string, NutritionTotals> Keyed Y-m-d
     */
    public function dailyTotals(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = DB::table('meal_items')
            ->join('meals', 'meals.id', '=', 'meal_items.meal_id')
            ->where('meals.user_id', $user->id)
            ->whereBetween('meals.eaten_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('meals.eaten_on')
            ->orderBy('meals.eaten_on')
            ->selectRaw('meals.eaten_on as day, sum(meal_items.kcal) as kcal, sum(meal_items.protein_g) as protein_g, sum(meal_items.carbs_g) as carbs_g, sum(meal_items.fat_g) as fat_g, sum(meal_items.sugar_g) as sugar_g, sum(meal_items.added_sugar_g) as added_sugar_g, sum(meal_items.fibre_g) as fibre_g, sum(meal_items.sodium_mg) as sodium_mg, count(*) as food_count, count(*) filter (where meal_items.sugar_g is not null or meal_items.added_sugar_g is not null or meal_items.fibre_g is not null or meal_items.sodium_mg is not null) as extras_known')
            ->get();

        $days = [];
        foreach ($rows as $row) {
            $days[(string) $row->day] = new NutritionTotals(
                (int) $row->kcal,
                round((float) $row->protein_g, 1),
                round((float) $row->carbs_g, 1),
                round((float) $row->fat_g, 1),
                $row->sugar_g === null ? null : round((float) $row->sugar_g, 1),
                $row->added_sugar_g === null ? null : round((float) $row->added_sugar_g, 1),
                $row->fibre_g === null ? null : round((float) $row->fibre_g, 1),
                $row->sodium_mg === null ? null : (int) $row->sodium_mg,
                (int) $row->food_count,
                (int) $row->extras_known,
            );
        }

        return $days;
    }
}
