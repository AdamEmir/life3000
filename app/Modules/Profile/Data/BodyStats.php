<?php

namespace App\Modules\Profile\Data;

use App\Modules\Profile\Enums\ActivityLevel;
use App\Modules\Profile\Enums\Goal;
use App\Modules\Profile\Enums\Sex;

/**
 * Inputs of the daily-target calculation.
 */
final readonly class BodyStats
{
    /**
     * @param  Sex  $sex  Sex for the Mifflin-St Jeor constant
     * @param  int  $heightCm  Height in centimetres
     * @param  int  $ageYears  Completed years
     * @param  float  $weightKg  Current weight in kilograms
     * @param  ActivityLevel  $activity  Weekly activity level
     * @param  Goal  $goal  Lose, maintain or gain
     */
    public function __construct(
        public Sex $sex,
        public int $heightCm,
        public int $ageYears,
        public float $weightKg,
        public ActivityLevel $activity,
        public Goal $goal,
    ) {}
}
