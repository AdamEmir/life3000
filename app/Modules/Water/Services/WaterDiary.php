<?php

namespace App\Modules\Water\Services;

use App\Models\User;
use App\Modules\Water\Data\WaterDay;
use Carbon\CarbonImmutable;

/**
 * What a user drank on a day.
 */
class WaterDiary
{
    public function __construct(private readonly WaterGoal $goal) {}

    /**
     * The glasses and millilitres logged on a local day, with the user's goal.
     */
    public function forDay(User $user, CarbonImmutable $day): WaterDay
    {
        $date = $day->toDateString();
        $totals = $user->waterLogs()
            ->whereDate('drunk_on', $date)
            ->toBase()
            ->selectRaw('count(*) as glasses, coalesce(sum(ml), 0) as ml')
            ->first();

        return new WaterDay($date, (int) $totals->glasses, (int) $totals->ml, $this->goal->for($user));
    }
}
