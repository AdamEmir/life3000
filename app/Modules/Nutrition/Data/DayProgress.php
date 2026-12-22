<?php

namespace App\Modules\Nutrition\Data;

use App\Modules\Profile\Data\DailyTargets;

/**
 * What a day's food adds up to, and how that compares to the targets (when the profile has any).
 */
final readonly class DayProgress
{
    /**
     * @param  NutritionTotals  $eaten  Everything logged for the day
     * @param  DailyTargets|null  $targets  The daily targets, null without a complete profile
     * @param  NutritionTotals|null  $remaining  Target minus eaten per field (negative = over), null without targets
     * @param  int|null  $kcalPercent  Eaten kcal as a percent of the kcal target, not capped; null without targets
     */
    public function __construct(
        public NutritionTotals $eaten,
        public ?DailyTargets $targets,
        public ?NutritionTotals $remaining,
        public ?int $kcalPercent,
    ) {}
}
