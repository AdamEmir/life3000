<?php

namespace App\Modules\Nutrition\Services;

use App\Models\User;
use App\Modules\Nutrition\Data\FoodTrendsData;
use App\Modules\Nutrition\Data\NutritionTotals;
use App\Modules\Nutrition\Data\TrendAverages;
use App\Modules\Nutrition\Data\TrendDay;
use App\Modules\Nutrition\Enums\FoodTrendRange;
use App\Modules\Profile\Data\DailyTargets;

/**
 * Daily calories and protein over a range, with averages per logged day.
 */
class FoodTrends
{
    public function __construct(private FoodDiary $diary, private NutrientLimits $limits) {}

    /**
     * The range ending on the user's today: every date in it (days without food are null gaps), and averages that
     * divide by the logged days only. Each extra is averaged over the logged days that know it.
     */
    public function for(User $user, FoodTrendRange $range): FoodTrendsData
    {
        $to = $user->today();
        $from = $range->since($to);
        $totals = $this->diary->dailyTotals($user, $from, $to);
        $targets = DailyTargets::fromProfile($user->profile);
        $limits = $this->limits->for($targets);

        $days = [];
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $eaten = $totals[$date] ?? null;
            $days[] = new TrendDay($date, $eaten?->kcal, $eaten?->proteinG);
        }

        $logged = array_values($totals);
        $count = count($logged);
        $added = $this->known($logged, fn (NutritionTotals $t) => $t->addedSugarG);
        $fibre = $this->known($logged, fn (NutritionTotals $t) => $t->fibreG);
        $sodium = $this->known($logged, fn (NutritionTotals $t) => $t->sodiumMg);

        return new FoodTrendsData(
            $range->value,
            $from->toDateString(),
            $to->toDateString(),
            $days,
            $count,
            $targets,
            $limits,
            new TrendAverages(
                $count === 0 ? null : (int) round(array_sum(array_map(fn (NutritionTotals $t) => $t->kcal, $logged)) / $count),
                $count === 0 ? null : round(array_sum(array_map(fn (NutritionTotals $t) => $t->proteinG, $logged)) / $count, 1),
                $added === [] ? null : round(array_sum($added) / count($added), 1),
                count($added),
                $fibre === [] ? null : round(array_sum($fibre) / count($fibre), 1),
                count($fibre),
                $sodium === [] ? null : (int) round(array_sum($sodium) / count($sodium)),
                count($sodium),
                count(array_filter($sodium, fn (int|float $mg) => $mg > $limits->sodiumMaxMg)),
            ),
        );
    }

    /**
     * The non-null values of one extra over the logged days.
     *
     * @param  list<NutritionTotals>  $logged
     * @param  callable(NutritionTotals): (int|float|null)  $pick
     * @return list<int|float>
     */
    private function known(array $logged, callable $pick): array
    {
        return array_values(array_filter(array_map($pick, $logged), fn ($v) => $v !== null));
    }
}
