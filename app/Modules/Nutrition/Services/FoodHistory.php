<?php

namespace App\Modules\Nutrition\Services;

use App\Models\User;
use App\Modules\Nutrition\Data\HistoryFoodData;
use App\Modules\Nutrition\Data\PastFoodData;
use App\Modules\Nutrition\Data\UsualMealData;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Models\Meal;
use Illuminate\Support\Facades\DB;

/**
 * What the user has eaten before: usual meals and a distinct list of past foods, for quick logging.
 */
class FoodHistory
{
    private const USUAL_DAYS = 30;

    private const USUAL_PER_TYPE = 4;

    private const HISTORY_LIMIT = 200;

    /**
     * The meals the user logs most often, per meal type, over the last 30 days (today included).
     *
     * Meals with the same foods (names compared lower-cased and trimmed) form one group, ranked by how often
     * they were logged, then by recency. A group shows its latest meal's items.
     *
     * @return array<string, list<UsualMealData>> Every meal type is a key, possibly with an empty list
     */
    public function usualMeals(User $user): array
    {
        $since = $user->today()->subDays(self::USUAL_DAYS - 1)->toDateString();

        $meals = $user->meals()
            ->where('eaten_on', '>=', $since)
            ->with('items')
            ->orderByDesc('eaten_on')
            ->orderByDesc('id')
            ->get();

        $usual = [];

        foreach (MealType::cases() as $type) {
            $groups = [];

            // Newest first, so the first meal seen in a group is its latest.
            foreach ($meals->where('meal_type', $type) as $meal) {
                $key = $this->groupKey($meal);

                if ($key === null) {
                    continue;
                }

                $groups[$key]['latest'] ??= $meal;
                $groups[$key]['times'] = ($groups[$key]['times'] ?? 0) + 1;
            }

            // PHP's sort is stable and the groups are already newest first, so ties keep the most recent first.
            uasort($groups, fn (array $a, array $b) => $b['times'] <=> $a['times']);

            $usual[$type->value] = array_values(array_map(
                function (array $group): UsualMealData {
                    $foods = array_values($group['latest']->items->map(PastFoodData::fromItem(...))->all());

                    return new UsualMealData($foods, array_sum(array_map(fn (PastFoodData $f) => $f->kcal, $foods)), $group['times']);
                },
                array_slice($groups, 0, self::USUAL_PER_TYPE),
            ));
        }

        return $usual;
    }

    /**
     * The user's distinct foods (by lower-cased, trimmed name), the 200 used most recently, newest first.
     *
     * Numbers come from the latest use; uses counts every logged item of that name.
     *
     * @return list<HistoryFoodData>
     */
    public function foods(User $user): array
    {
        $rows = DB::select(<<<'SQL'
            select name, quantity, unit, kcal, protein_g, carbs_g, fat_g, sugar_g, added_sugar_g, fibre_g, sodium_mg, uses
            from (
                select distinct on (lower(trim(mi.name)))
                    mi.id, mi.name, mi.quantity, mi.unit, mi.kcal, mi.protein_g, mi.carbs_g, mi.fat_g,
                    mi.sugar_g, mi.added_sugar_g, mi.fibre_g, mi.sodium_mg,
                    m.eaten_on,
                    count(*) over (partition by lower(trim(mi.name))) as uses
                from meal_items mi
                join meals m on m.id = mi.meal_id
                where m.user_id = ?
                order by lower(trim(mi.name)), m.eaten_on desc, mi.id desc
            ) latest
            order by eaten_on desc, id desc
            limit ?
            SQL, [$user->id, self::HISTORY_LIMIT]);

        return array_values(array_map(function (object $row): HistoryFoodData {
            $r = (array) $row;

            return new HistoryFoodData(
                new PastFoodData($r['name'], (float) $r['quantity'], $r['unit'], (int) $r['kcal'], (float) $r['protein_g'], (float) $r['carbs_g'], (float) $r['fat_g'],
                    $r['sugar_g'] === null ? null : (float) $r['sugar_g'],
                    $r['added_sugar_g'] === null ? null : (float) $r['added_sugar_g'],
                    $r['fibre_g'] === null ? null : (float) $r['fibre_g'],
                    $r['sodium_mg'] === null ? null : (int) $r['sodium_mg'],
                ),
                (int) $r['uses'],
            );
        }, $rows));
    }

    /**
     * The meal's distinct item names, lower-cased, trimmed and sorted; null for a meal without foods.
     */
    private function groupKey(Meal $meal): ?string
    {
        $names = $meal->items->map(fn ($item) => mb_strtolower(trim($item->name)))->unique()->sort()->values();

        return $names->isEmpty() ? null : $names->implode("\n");
    }
}
