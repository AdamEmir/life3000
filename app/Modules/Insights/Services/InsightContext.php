<?php

namespace App\Modules\Insights\Services;

use App\Models\User;
use App\Modules\Insights\Data\ChatSummary;
use App\Modules\Insights\Data\SummaryCar;
use App\Modules\Insights\Data\SummaryDay;
use App\Modules\Insights\Data\SummaryFoodDay;
use App\Modules\Insights\Data\SummaryMeasurements;
use App\Modules\Insights\Data\SummaryPreviousWeeks;
use App\Modules\Insights\Data\SummarySite;
use App\Modules\Insights\Data\SummaryTargets;
use App\Modules\Insights\Data\SummaryWeeklyWeight;
use App\Modules\Insights\Data\SummaryWeighIn;
use App\Modules\Insights\Data\SummaryWeight;
use App\Modules\Insights\Data\WeekSummary;
use App\Modules\Nutrition\Data\NutritionTotals;
use App\Modules\Nutrition\Services\FoodDiary;
use App\Modules\Profile\Data\DailyTargets;
use App\Modules\Vehicles\Services\UpcomingServices;
use App\Modules\Weight\Enums\MeasurementSite;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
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
     */
    public function forWeek(User $user, CarbonImmutable $weekStart): WeekSummary
    {
        $from = $weekStart->startOfDay();
        $to = $from->addDays(6);
        $targets = DailyTargets::fromProfile($user->profile);

        $food = $this->diary->dailyTotals($user, $from->subDays(28), $to);

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $from->addDays($i);
            $eaten = $food[$date->toDateString()] ?? null;
            $days[] = new SummaryDay(
                date: $date->toDateString(),
                weekday: $date->format('D'),
                loggedFood: $eaten !== null,
                kcal: $eaten?->kcal,
                proteinG: $eaten?->proteinG,
                carbsG: $eaten?->carbsG,
                fatG: $eaten?->fatG,
                kcalPctOfTarget: $eaten !== null && $targets !== null && $targets->kcal > 0
                    ? (int) round($eaten->kcal / $targets->kcal * 100)
                    : null,
            );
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
            $entries[] = new SummaryWeighIn((string) $date, $value);
        }

        return new WeekSummary(
            from: $from->toDateString(),
            to: $to->toDateString(),
            targets: $this->targets($user, $targets),
            days: $days,
            previousWeeks: new SummaryPreviousWeeks(
                daysWithFood: $count,
                avgKcal: $avgKcal === null ? null : (int) round($avgKcal),
                avgProteinG: self::oneDecimal($average(fn (NutritionTotals $t) => $t->proteinG)),
                avgCarbsG: self::oneDecimal($average(fn (NutritionTotals $t) => $t->carbsG)),
                avgFatG: self::oneDecimal($average(fn (NutritionTotals $t) => $t->fatG)),
            ),
            weight: new SummaryWeight(
                entries: $entries,
                latestKg: $kg === [] ? null : end($kg),
                changeOverWeekKg: $change($this->averageEndingOn($kg, $from->subDay())),
                changeOver4WeeksKg: $change($this->averageEndingOn($kg, $to->subDays(28))),
                goalKg: $this->goalKg($user),
            ),
            measurements: $this->measurements($user, $to),
            cars: $this->cars($user),
        );
    }

    /**
     * The latest tape measurement per site (within 35 days up to $to), its change against the newest one dated on
     * or before $to − 28 days, and the waist-to-height ratio. Numbers only, never notes.
     */
    private function measurements(User $user, CarbonImmutable $to): SummaryMeasurements
    {
        $rows = $user->bodyMeasurements()
            ->whereBetween('measured_on', [$to->subDays(34)->toDateString(), $to->toDateString()])
            ->orderBy('measured_on')->get();
        $cutoff = $to->subDays(28)->toDateString();

        $sites = [];
        $waist = null;
        foreach (MeasurementSite::cases() as $site) {
            $latest = null;
            $latestOn = null;
            foreach ($rows as $row) {
                $value = $row->{$site->column()};
                if ($value !== null) {
                    $latest = (float) $value;
                    $latestOn = $row->measured_on->toDateString();
                }
            }

            if ($latest === null) {
                continue;
            }

            // The comparison point has no lower bound; a latest reading that is itself that old has nothing to compare to.
            $then = $latestOn <= $cutoff ? null : $user->bodyMeasurements()
                ->where('measured_on', '<=', $cutoff)->whereNotNull($site->column())
                ->orderByDesc('measured_on')->value($site->column());

            $sites[] = new SummarySite($site->value, $latest, $then === null ? null : round($latest - (float) $then, 1));
            if ($site === MeasurementSite::Waist) {
                $waist = $latest;
            }
        }

        $height = (float) $user->profile?->height_cm;

        return new SummaryMeasurements($sites, $waist === null || $height <= 0 ? null : round($waist / $height, 2));
    }

    /**
     * The summary the chat answers from: the last 30 days of food, weekly weights over 12 weeks and the cars.
     */
    public function forChat(User $user, CarbonImmutable $today): ChatSummary
    {
        $today = $today->startOfDay();
        $food = $this->diary->dailyTotals($user, $today->subDays(29), $today);

        $eaten = [];
        foreach ($food as $date => $totals) {
            $eaten[] = SummaryFoodDay::fromTotals((string) $date, $totals);
        }

        $firstWeek = $today->startOfWeek(CarbonInterface::MONDAY)->subWeeks(11);
        $weeks = [];
        foreach ($this->weightByDate($user, $firstWeek, $today) as $date => $kg) {
            $weeks[CarbonImmutable::parse($date)->startOfWeek(CarbonInterface::MONDAY)->toDateString()][] = $kg;
        }
        $weekly = [];
        foreach ($weeks as $weekStart => $values) {
            $weekly[] = new SummaryWeeklyWeight((string) $weekStart, round(array_sum($values) / count($values), 2));
        }

        $latest = $user->weightEntries()->where('measured_on', '<=', $today->toDateString())
            ->orderByDesc('measured_on')->first();

        return new ChatSummary(
            today: $today->toDateString(),
            targets: $this->targets($user, DailyTargets::fromProfile($user->profile)),
            foodLast30Days: $eaten,
            daysWithoutFood: 30 - count($eaten),
            weightWeeklyAvg: $weekly,
            latestWeight: $latest === null ? null : new SummaryWeighIn($latest->measured_on->toDateString(), (float) $latest->weight_kg),
            goalKg: $this->goalKg($user),
            cars: $this->cars($user),
        );
    }

    /**
     * The targets with the profile's goal; null without targets (no body profile).
     */
    private function targets(User $user, ?DailyTargets $targets): ?SummaryTargets
    {
        return $targets === null ? null : SummaryTargets::fromTargets($targets, $user->profile->goal);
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
     * @return list<SummaryCar>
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
                $cars[] = new SummaryCar(
                    name: mb_substr($vehicle->name, 0, self::NAME_CHARS),
                    service: mb_substr($next->name, 0, self::NAME_CHARS),
                    status: $next->status,
                    dueOn: $next->dueOn,
                    dueKm: $next->dueKm,
                );
            }
        }

        return $cars;
    }
}
