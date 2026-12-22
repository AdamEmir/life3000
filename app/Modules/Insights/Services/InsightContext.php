<?php

namespace App\Modules\Insights\Services;

use App\Models\User;
use App\Modules\Nutrition\Data\NutritionTotals;
use App\Modules\Nutrition\Services\FoodDiary;
use App\Modules\Profile\Data\DailyTargets;
use App\Modules\Vehicles\Services\UpcomingServices;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Compact, privacy-safe summaries of a user's logs for the model: numbers, dates, targets and service statuses only,
 * never meal or food names, notes, photos or raw rows. Weeks run Monday to Sunday in the user's time zone.
 */
class InsightContext
{
    private const int NAME_CHARS = 40;

    /**
     * @param  FoodDiary  $diary  Per-day food totals
     * @param  UpcomingServices  $services  A car's next due service
     */
    public function __construct(
        private readonly FoodDiary $diary,
        private readonly UpcomingServices $services,
    ) {}

    /**
     * Distinct dates in $from … $to (inclusive) on which the user logged a meal or a weight.
     */
    public function loggedDays(User $user, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $range = [$from->toDateString(), $to->toDateString()];

        $meals = DB::table('meals')->where('user_id', $user->id)->whereBetween('eaten_on', $range)->select('eaten_on as day');
        $weights = DB::table('weight_entries')->where('user_id', $user->id)->whereBetween('measured_on', $range)->select('measured_on as day');

        return DB::query()->fromSub($meals->union($weights), 'logged')->count();
    }

    /**
     * The summary of one week for the weekly insight.
     *
     * @param  CarbonImmutable  $weekStart  The Monday the week starts on
     * @return array<string, mixed>
     */
    public function forWeek(User $user, CarbonImmutable $weekStart): array
    {
        $from = $weekStart->startOfDay();
        $to = $from->addDays(6);
        $targets = DailyTargets::fromProfile($user->profile);

        $food = $this->diary->dailyTotals($user, $from->subDays(28), $to);

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $from->addDays($i);
            $eaten = $food[$date->toDateString()] ?? null;
            $days[] = [
                'date' => $date->toDateString(),
                'weekday' => $date->format('D'),
                'logged_food' => $eaten !== null,
                'kcal' => $eaten?->kcal,
                'protein_g' => $eaten?->proteinG,
                'carbs_g' => $eaten?->carbsG,
                'fat_g' => $eaten?->fatG,
                'kcal_pct_of_target' => $eaten !== null && $targets !== null && $targets->kcal > 0
                    ? (int) round($eaten->kcal / $targets->kcal * 100)
                    : null,
            ];
        }

        $previous = array_filter($food, fn (string $date) => $date < $from->toDateString(), ARRAY_FILTER_USE_KEY);
        $count = count($previous);
        $average = fn (callable $pick): ?float => $count === 0 ? null : array_sum(array_map($pick, $previous)) / $count;
        $avgKcal = $average(fn (NutritionTotals $t) => $t->kcal);

        $kg = $this->weightByDate($user, $to->subDays(34), $to);
        $avgToday = $this->averageEndingOn($kg, $to);
        $change = fn (?float $then): ?float => $avgToday === null || $then === null ? null : round($avgToday - $then, 2);

        $inWeek = array_filter($kg, fn (string $date) => $date >= $from->toDateString(), ARRAY_FILTER_USE_KEY);
        $entries = [];
        foreach ($inWeek as $date => $value) {
            $entries[] = ['date' => $date, 'kg' => $value];
        }

        return [
            'week' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'targets' => $this->targets($user, $targets),
            'days' => $days,
            'previous_4_weeks' => [
                'days_with_food' => $count,
                'avg_kcal' => $avgKcal === null ? null : (int) round($avgKcal),
                'avg_protein_g' => self::oneDecimal($average(fn (NutritionTotals $t) => $t->proteinG)),
                'avg_carbs_g' => self::oneDecimal($average(fn (NutritionTotals $t) => $t->carbsG)),
                'avg_fat_g' => self::oneDecimal($average(fn (NutritionTotals $t) => $t->fatG)),
            ],
            'weight' => [
                'entries' => $entries,
                'latest_kg' => $kg === [] ? null : end($kg),
                'change_over_week_kg' => $change($this->averageEndingOn($kg, $from->subDay())),
                'change_over_4_weeks_kg' => $change($this->averageEndingOn($kg, $to->subDays(28))),
                'goal_kg' => $this->goalKg($user),
            ],
            'cars' => $this->cars($user),
        ];
    }

    /**
     * The summary the chat answers from: the last 30 days of food, weekly weights over 12 weeks and the cars.
     *
     * @return array<string, mixed>
     */
    public function forChat(User $user, CarbonImmutable $today): array
    {
        $today = $today->startOfDay();
        $food = $this->diary->dailyTotals($user, $today->subDays(29), $today);

        $eaten = [];
        foreach ($food as $date => $totals) {
            $eaten[] = [
                'date' => $date,
                'kcal' => $totals->kcal,
                'protein_g' => $totals->proteinG,
                'carbs_g' => $totals->carbsG,
                'fat_g' => $totals->fatG,
            ];
        }

        $firstWeek = $today->startOfWeek()->subWeeks(11);
        $weeks = [];
        foreach ($this->weightByDate($user, $firstWeek, $today) as $date => $kg) {
            $weeks[CarbonImmutable::parse($date)->startOfWeek()->toDateString()][] = $kg;
        }
        $weekly = [];
        foreach ($weeks as $weekStart => $values) {
            $weekly[] = ['week_start' => $weekStart, 'avg_kg' => round(array_sum($values) / count($values), 2)];
        }

        $latest = $user->weightEntries()->where('measured_on', '<=', $today->toDateString())
            ->orderByDesc('measured_on')->first();

        return [
            'today' => $today->toDateString(),
            'targets' => $this->targets($user, DailyTargets::fromProfile($user->profile)),
            'food_last_30_days' => $eaten,
            'days_without_food' => 30 - count($eaten),
            'weight_weekly_avg' => $weekly,
            'latest_weight' => $latest === null ? null : ['date' => $latest->measured_on->toDateString(), 'kg' => (float) $latest->weight_kg],
            'goal_kg' => $this->goalKg($user),
            'cars' => $this->cars($user),
        ];
    }

    /**
     * @return array{kcal: int, protein_g: int, carbs_g: int, fat_g: int, goal: string}|null
     */
    private function targets(User $user, ?DailyTargets $targets): ?array
    {
        return $targets === null ? null : [
            'kcal' => $targets->kcal,
            'protein_g' => $targets->proteinG,
            'carbs_g' => $targets->carbsG,
            'fat_g' => $targets->fatG,
            'goal' => $user->profile->goal->value,
        ];
    }

    private static function oneDecimal(?float $value): ?float
    {
        return $value === null ? null : round($value, 1);
    }

    private function goalKg(User $user): ?float
    {
        $goal = $user->profile?->goal_weight_kg;

        return $goal === null ? null : (float) $goal;
    }

    /**
     * Weights logged in $from … $to, oldest first.
     *
     * @return array<string, float> Keyed Y-m-d
     */
    private function weightByDate(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $kg = [];
        $rows = $user->weightEntries()
            ->whereBetween('measured_on', [$from->toDateString(), $to->toDateString()])
            ->orderBy('measured_on')->get(['measured_on', 'weight_kg']);

        foreach ($rows as $row) {
            $kg[$row->measured_on->toDateString()] = (float) $row->weight_kg;
        }

        return $kg;
    }

    /**
     * Mean of the weights dated $day − 6 … $day, or null when there are none.
     *
     * @param  array<string, float>  $kg  Weights keyed Y-m-d
     */
    private function averageEndingOn(array $kg, CarbonImmutable $day): ?float
    {
        $first = $day->subDays(6)->toDateString();
        $last = $day->toDateString();
        $sum = 0.0;
        $count = 0;

        foreach ($kg as $date => $value) {
            if ($date >= $first && $date <= $last) {
                $sum += $value;
                $count++;
            }
        }

        return $count === 0 ? null : $sum / $count;
    }

    /**
     * The next due service of up to max_cars cars; cars without service history are left out.
     *
     * @return list<array{name: string, service: string, status: string, due_on: string|null, due_km: int|null}>
     */
    private function cars(User $user): array
    {
        $today = $user->today();
        $cars = [];

        $vehicles = $user->vehicles()->with(UpcomingServices::RELATIONS)
            ->orderBy('id')->limit((int) config('insights.max_cars'))->get();

        foreach ($vehicles as $vehicle) {
            $next = $this->services->forVehicle($vehicle, $today)->next();
            if ($next !== null) {
                $cars[] = [
                    'name' => mb_substr($vehicle->name, 0, self::NAME_CHARS),
                    'service' => mb_substr($next->name, 0, self::NAME_CHARS),
                    'status' => $next->status,
                    'due_on' => $next->dueOn,
                    'due_km' => $next->dueKm,
                ];
            }
        }

        return $cars;
    }
}
