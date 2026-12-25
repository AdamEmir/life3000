<?php

namespace App\Modules\Water\Data;

use App\Modules\Water\Enums\WaterGoalSource;

/**
 * A daily water goal.
 */
final readonly class WaterGoalData
{
    /**
     * @param  int  $ml  Goal in millilitres (a whole number of glasses)
     * @param  int  $glasses  Goal in glasses
     * @param  WaterGoalSource  $source  Where the goal comes from
     */
    public function __construct(
        public int $ml,
        public int $glasses,
        public WaterGoalSource $source,
    ) {}
}
