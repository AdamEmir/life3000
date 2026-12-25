<?php

namespace App\Modules\Nutrition\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Llm\Services\LlmDrafts;
use App\Modules\Nutrition\Data\SavedFoodData;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Services\BackgroundEstimates;
use App\Modules\Nutrition\Services\FoodDiary;
use App\Modules\Nutrition\Services\FoodHistory;
use App\Modules\Nutrition\Services\LoggingStreak;
use App\Modules\Nutrition\Services\NutrientLimits;
use App\Modules\Water\Services\WaterDiary;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The food page: one day of meals with its totals against the targets.
 */
class FoodDayController extends Controller
{
    /**
     * Show a day (?date=Y-m-d, from 2000-01-01 to the user's today; anything else shows today).
     *
     * Props: date, today, previousDate, nextDate (null on today), meals (breakfast to snack), estimates (AI estimates
     * still running or failed after their sheet closed, for this day), day (totals, targets,
     * remaining, kcal percent), water (WaterDay of the shown day: glasses against the goal), loggedDates (days of
     * the shown day's Monday-to-Sunday week with a meal), nutrientLimits (added sugar, fibre and sodium limits for
     * the user's targets), suggestedMealType for the user's current local time and savedFoods (all of the
     * user's, by name) and aiAvailable (whether an AI provider is configured). usualMeals (up to 4 per meal type
     * from the last 30 days) and foodHistory (the 200 most recently used distinct foods) are deferred, in the
     * "history" group, so they load in one reload after the page paints.
     */
    public function index(Request $request, FoodDiary $diary, NutrientLimits $limits, FoodHistory $history, LlmDrafts $drafts, BackgroundEstimates $estimates, WaterDiary $water, LoggingStreak $streak): Response
    {
        $user = $request->user();
        $today = $user->today();
        $date = $this->dayFrom($request->query('date'), $today);
        $food = $diary->forDay($user, $date);

        return Inertia::render('nutrition/Index', [
            'date' => $date->toDateString(),
            'today' => $today->toDateString(),
            'previousDate' => $date->subDay()->toDateString(),
            'nextDate' => $date->equalTo($today) ? null : $date->addDay()->toDateString(),
            'meals' => $food->meals,
            'estimates' => $estimates->forDay($user, $date),
            'day' => $food->day,
            'water' => $water->forDay($user, $date),
            'loggedDates' => $streak->loggedDates($user, $date->startOfWeek(CarbonInterface::MONDAY), $date->endOfWeek(CarbonInterface::SUNDAY)),
            'nutrientLimits' => $limits->for($food->day->targets),
            'savedFoods' => $user->savedFoods()->orderByRaw('lower(name)')->get()->map(SavedFoodData::fromFood(...))->all(),
            'aiAvailable' => $drafts->available(),
            'usualMeals' => Inertia::defer(fn () => $history->usualMeals($user), 'history'),
            'foodHistory' => Inertia::defer(fn () => $history->foods($user), 'history'),
            'suggestedMealType' => MealType::suggestedAt(CarbonImmutable::now($user->timezone))->value,
        ]);
    }

    /**
     * The asked day when it is a real Y-m-d from 2000-01-01 to today, else today.
     */
    private function dayFrom(mixed $value, CarbonImmutable $today): CarbonImmutable
    {
        if (! is_string($value) || $value < '2000-01-01' || $value > $today->toDateString()) {
            return $today;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $today->getTimezone());
        } catch (InvalidFormatException) {
            return $today;
        }

        // createFromFormat rolls "2026-02-30" over to March, so only a date that reads back the same is real.
        return $date !== null && $date->toDateString() === $value ? $date : $today;
    }
}
