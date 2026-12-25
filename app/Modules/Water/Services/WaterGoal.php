<?php

namespace App\Modules\Water\Services;

use App\Models\User;
use App\Modules\Water\Data\WaterGoalData;
use App\Modules\Water\Enums\WaterGoalSource;
use App\Modules\Water\Models\WaterLog;

/**
 * A user's daily water goal.
 */
class WaterGoal
{
    private const int ML_PER_KG = 35;

    private const int MIN_ML = 1500;

    private const int MAX_ML = 4000;

    private const int DEFAULT_ML = 2000;

    /**
     * The user's own goal when set; else 35 ml per kg of the latest weight (1.5 to 4 L, in whole glasses, half a
     * glass rounds up); else 2 litres.
     */
    public function for(User $user): WaterGoalData
    {
        $custom = $user->profile?->water_goal_ml;

        if ($custom !== null) {
            return $this->data((int) $custom, WaterGoalSource::Custom);
        }

        $kg = $user->latestWeightEntry?->weight_kg;

        if ($kg === null) {
            return $this->data(self::DEFAULT_ML, WaterGoalSource::Default);
        }

        $ml = max(self::MIN_ML, min(self::MAX_ML, (float) $kg * self::ML_PER_KG));

        return $this->data(WaterLog::GLASS_ML * (int) round($ml / WaterLog::GLASS_ML), WaterGoalSource::Weight);
    }

    private function data(int $ml, WaterGoalSource $source): WaterGoalData
    {
        return new WaterGoalData($ml, (int) round($ml / WaterLog::GLASS_ML), $source);
    }
}
