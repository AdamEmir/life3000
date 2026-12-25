<?php

namespace App\Modules\Weight\Services;

use App\Models\User;
use App\Modules\Weight\Data\GoalEstimate;
use App\Modules\Weight\Enums\GoalStatus;
use Carbon\CarbonImmutable;

/**
 * Estimates when the user reaches their goal weight from a least-squares fit of the last 28 days.
 */
class GoalEstimator
{
    private const WINDOW_DAYS = 27;

    private const MIN_ENTRIES = 4;

    private const MIN_SPAN_DAYS = 14;

    private const REACHED_KG = 0.5;

    private const STEADY_KG_PER_DAY = 0.01;

    private const FAR_DAYS = 730;

    /**
     * Estimate the goal date for the user, reading only their own entries.
     */
    public function estimate(User $user): GoalEstimate
    {
        $goalRaw = $user->profile?->goal_weight_kg;
        if ($goalRaw === null) {
            return new GoalEstimate(GoalStatus::NoGoal);
        }
        $goal = (float) $goalRaw;

        $latest = $user->latestWeightEntry;
        if ($latest !== null && abs((float) $latest->weight_kg - $goal) <= self::REACHED_KG) {
            return new GoalEstimate(GoalStatus::Reached, $goal);
        }

        $today = $user->today();
        $entries = $user->weightEntries()
            ->whereDate('measured_on', '>=', $today->subDays(self::WINDOW_DAYS)->toDateString())
            ->whereDate('measured_on', '<=', $today->toDateString())
            ->orderBy('measured_on')
            ->get();

        if ($entries->count() < self::MIN_ENTRIES) {
            return new GoalEstimate(GoalStatus::NotEnoughData, $goal);
        }

        $last = $entries->last();
        $firstDate = $entries->first()->measured_on->startOfDay();
        $lastDate = $last->measured_on->startOfDay();
        $lastX = (float) $firstDate->diffInDays($lastDate);
        if ($lastX < self::MIN_SPAN_DAYS) {
            return new GoalEstimate(GoalStatus::NotEnoughData, $goal);
        }

        $points = $entries->map(fn ($e) => [
            (float) $firstDate->diffInDays($e->measured_on->startOfDay()),
            (float) $e->weight_kg,
        ])->all();

        $n = count($points);
        $meanX = array_sum(array_column($points, 0)) / $n;
        $meanY = array_sum(array_column($points, 1)) / $n;
        $sxx = 0.0;
        $sxy = 0.0;
        foreach ($points as [$x, $y]) {
            $sxx += ($x - $meanX) ** 2;
            $sxy += ($x - $meanX) * ($y - $meanY);
        }

        $slope = $sxy / $sxx;
        $weekly = round($slope * 7, 2);

        if (abs($slope) < self::STEADY_KG_PER_DAY) {
            return new GoalEstimate(GoalStatus::Steady, $goal, null, $weekly);
        }

        // Direction comes from the latest actual weight, so one noisy fit never points backwards.
        $toGo = $goal - (float) $last->weight_kg;
        if (($slope > 0) !== ($toGo > 0)) {
            return new GoalEstimate(GoalStatus::Away, $goal, null, $weekly);
        }

        $tooFast = abs($slope * 7) > 0.01 * (float) $last->weight_kg;

        // Distance comes from the fitted line projected to today, so a stale last entry never gives a past date.
        // Rebuilt from the date alone so the user's timezone offset never leaves a fractional day.
        $todayDate = CarbonImmutable::parse($today->toDateString());
        $todayX = (float) $firstDate->diffInDays($todayDate);
        $fittedToday = $meanY + $slope * ($todayX - $meanX);

        // Rounding first keeps float noise (49.0000001) from becoming 50 days.
        $days = max(0, (int) ceil(round(($goal - $fittedToday) / $slope, 6)));
        if ($days > self::FAR_DAYS) {
            return new GoalEstimate(GoalStatus::Far, $goal, null, $weekly, $tooFast);
        }

        return new GoalEstimate(GoalStatus::OnTrack, $goal, $todayDate->addDays($days)->toDateString(), $weekly, $tooFast);
    }
}
