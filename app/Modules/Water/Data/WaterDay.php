<?php

namespace App\Modules\Water\Data;

/**
 * The water drunk on one day against the goal.
 */
final readonly class WaterDay
{
    /**
     * @param  string  $date  Y-m-d
     * @param  int  $glasses  Glasses logged
     * @param  int  $ml  Millilitres logged
     * @param  WaterGoalData  $goal  The daily goal
     */
    public function __construct(
        public string $date,
        public int $glasses,
        public int $ml,
        public WaterGoalData $goal,
    ) {}
}
