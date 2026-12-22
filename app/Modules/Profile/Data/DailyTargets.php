<?php

namespace App\Modules\Profile\Data;

use App\Modules\Profile\Models\Profile;

/**
 * Daily calorie and macro targets.
 */
final readonly class DailyTargets
{
    /**
     * @param  int  $kcal  Calories per day, rounded to 10
     * @param  int  $proteinG  Protein in grams
     * @param  int  $carbsG  Carbohydrate in grams
     * @param  int  $fatG  Fat in grams
     */
    public function __construct(
        public int $kcal,
        public int $proteinG,
        public int $carbsG,
        public int $fatG,
    ) {}

    /**
     * The targets saved on a body profile; null when the user has no profile yet.
     */
    public static function fromProfile(?Profile $profile): ?self
    {
        return $profile === null ? null : new self(
            $profile->target_kcal,
            $profile->target_protein_g,
            $profile->target_carbs_g,
            $profile->target_fat_g,
        );
    }
}
