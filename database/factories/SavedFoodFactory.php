<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Nutrition\Models\SavedFood;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedFood>
 */
class SavedFoodFactory extends Factory
{
    /**
     * Default state: a one-serving food with a unique name.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->words(3, true),
            'serving_quantity' => 1,
            'serving_unit' => null,
            'kcal' => fake()->numberBetween(50, 800),
            'protein_g' => fake()->randomFloat(1, 0, 50),
            'carbs_g' => fake()->randomFloat(1, 0, 100),
            'fat_g' => fake()->randomFloat(1, 0, 50),
        ];
    }
}
