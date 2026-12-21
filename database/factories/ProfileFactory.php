<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Profile\Enums\ActivityLevel;
use App\Modules\Profile\Enums\Goal;
use App\Modules\Profile\Enums\Sex;
use App\Modules\Profile\Models\Profile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    /**
     * Default state: an adult with plausible targets.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'height_cm' => fake()->numberBetween(150, 190),
            'sex' => fake()->randomElement(Sex::cases()),
            'birth_date' => fake()->dateTimeBetween('-50 years', '-20 years')->format('Y-m-d'),
            'activity_level' => ActivityLevel::Moderate,
            'goal' => Goal::Maintain,
            'goal_weight_kg' => null,
            'target_kcal' => 2200,
            'target_protein_g' => 130,
            'target_carbs_g' => 270,
            'target_fat_g' => 60,
        ];
    }
}
