<?php

namespace App\Modules\Nutrition\Services;

use App\Modules\Nutrition\Data\NutrientLimitsData;
use App\Modules\Profile\Data\DailyTargets;

/**
 * The daily limits for added sugar, fibre and sodium (config/nutrition.php).
 */
class NutrientLimits
{
    /**
     * Limits for a user: added sugar is a share of the kcal target (4 kcal per gram), or a fixed amount without targets.
     */
    public function for(?DailyTargets $targets): NutrientLimitsData
    {
        $addedSugar = $targets === null
            ? (int) config('nutrition.limits.added_sugar_fallback_g')
            : (int) round($targets->kcal * (float) config('nutrition.limits.added_sugar_energy_share') / 4);

        return new NutrientLimitsData(
            $addedSugar,
            (int) config('nutrition.limits.fibre_min_g'),
            (int) config('nutrition.limits.sodium_max_mg'),
        );
    }
}
