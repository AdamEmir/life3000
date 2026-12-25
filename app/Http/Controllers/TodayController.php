<?php

namespace App\Http\Controllers;

use App\Modules\Insights\Services\WeeklyInsights;
use App\Modules\Nutrition\Services\FoodDiary;
use App\Modules\Nutrition\Services\LoggingStreak;
use App\Modules\Vehicles\Services\UpcomingServices;
use App\Modules\Water\Services\WaterDiary;
use App\Modules\Weight\Data\LatestWeight;
use App\Modules\Weight\Services\GoalEstimator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Today page: what was eaten today against the daily targets, latest weight and its 7-day change, the most urgent car service and the weekly insight.
 */
class TodayController extends Controller
{
    /**
     * Show the Today page.
     *
     * Props: day (today's totals, eaten against targets; targets are null until the body profile is saved), meals
     * (today's, breakfast to snack), latestWeight (null without entries) and
     * weightChange7d: latest weight minus the newest entry dated at least 7 days before the latest entry's date
     * (null when no such entry exists); goalEstimate (GoalEstimate DTO); nextService: the most urgent car service
     * with history (null without one) and hasVehicles; insight: the card of this week's insight (InsightTeaserData: status upcoming, too_few_days, pending,
     * ready or failed, the headline when ready and the week's Monday; null without an AI provider) water (WaterDay: today's glasses against the goal), today (Y-m-d), streak (days in a row with a meal) and loggedDates (the days of this Monday-to-Sunday week with a meal). Everything is read
     * through the signed-in user's relations.
     */
    public function __invoke(Request $request, UpcomingServices $upcoming, FoodDiary $diary, WeeklyInsights $insights, GoalEstimator $estimator, WaterDiary $water, LoggingStreak $streak): Response
    {
        $user = $request->user();
        $latest = $user->latestWeightEntry;
        $today = $user->today();
        $food = $diary->forDay($user, $today);

        $change = null;
        if ($latest !== null) {
            $earlier = $user->weightEntries()
                ->whereDate('measured_on', '<=', $latest->measured_on->subDays(7)->toDateString())
                ->orderByDesc('measured_on')
                ->first();

            $change = $earlier === null ? null : round((float) $latest->weight_kg - (float) $earlier->weight_kg, 2);
        }

        return Inertia::render('Dashboard', [
            'day' => $food->day,
            'meals' => $food->meals,
            'latestWeight' => LatestWeight::fromEntry($latest),
            'weightChange7d' => $change,
            'goalEstimate' => $estimator->estimate($user),
            'nextService' => $upcoming->mostUrgentFor($user),
            'hasVehicles' => $user->vehicles()->exists(),
            'water' => $water->forDay($user, $user->today()),
            'today' => $today->toDateString(),
            'streak' => $streak->current($user),
            'loggedDates' => $streak->loggedDates($user, $today->startOfWeek(CarbonInterface::MONDAY), $today->endOfWeek(CarbonInterface::SUNDAY)),
            'insight' => $insights->teaser($user, CarbonImmutable::now()),
        ]);
    }
}
