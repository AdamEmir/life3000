<?php

namespace App\Modules\Nutrition\Data;

use App\Modules\Profile\Data\DailyTargets;

/**
 * Everything the food trends page shows for one range.
 */
final readonly class FoodTrendsData
{
    /**
     * @param  string  $range  The range value (7d, 30d or 90d)
     * @param  string  $from  First day, Y-m-d
     * @param  string  $to  Last day (the user's today), Y-m-d
     * @param  list<TrendDay>  $days  Every day of the range, oldest first
     * @param  int  $loggedDays  Days of the range with food
     * @param  DailyTargets|null  $targets  The user's current targets; null without a profile
     */
    public function __construct(
        public string $range,
        public string $from,
        public string $to,
        public array $days,
        public int $loggedDays,
        public ?DailyTargets $targets,
        public NutrientLimitsData $limits,
        public TrendAverages $averages,
    ) {}
}
