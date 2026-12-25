<?php

namespace App\Modules\Profile\Data;

use App\Modules\Profile\Models\Profile;

/**
 * A saved body profile, as sent to the body settings page.
 */
final readonly class ProfileData
{
    /**
     * @param  int  $heightCm  Height in centimetres
     * @param  string  $sex  Sex enum value
     * @param  string  $birthDate  Y-m-d
     * @param  string  $activityLevel  ActivityLevel enum value
     * @param  string  $goal  Goal enum value
     * @param  float|null  $goalWeightKg  Goal weight, if set
     * @param  int  $targetKcal  Daily calories
     * @param  int  $targetProteinG  Daily protein in grams
     * @param  int  $targetCarbsG  Daily carbohydrate in grams
     * @param  int  $targetFatG  Daily fat in grams
     * @param  int|null  $waterGoalMl  Own daily water goal in ml, if set
     */
    public function __construct(
        public int $heightCm,
        public string $sex,
        public string $birthDate,
        public string $activityLevel,
        public string $goal,
        public ?float $goalWeightKg,
        public int $targetKcal,
        public int $targetProteinG,
        public int $targetCarbsG,
        public int $targetFatG,
        public ?int $waterGoalMl,
    ) {}

    /**
     * Build from a stored profile.
     */
    public static function fromProfile(Profile $profile): self
    {
        return new self(
            $profile->height_cm,
            $profile->sex->value,
            $profile->birth_date->toDateString(),
            $profile->activity_level->value,
            $profile->goal->value,
            $profile->goal_weight_kg === null ? null : (float) $profile->goal_weight_kg,
            $profile->target_kcal,
            $profile->target_protein_g,
            $profile->target_carbs_g,
            $profile->target_fat_g,
            $profile->water_goal_ml,
        );
    }
}
