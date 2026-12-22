<?php

namespace Database\Factories;

use App\Modules\Nutrition\Models\Meal;
use App\Modules\Nutrition\Models\MealItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MealItem>
 */
class MealItemFactory extends Factory
{
    /**
     * Default state: one serving of a food with plausible numbers.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'meal_id' => Meal::factory(),
            'name' => fake()->words(2, true),
            'quantity' => 1,
            'unit' => null,
            'kcal' => fake()->numberBetween(50, 800),
            'protein_g' => fake()->randomFloat(1, 0, 50),
            'carbs_g' => fake()->randomFloat(1, 0, 100),
            'fat_g' => fake()->randomFloat(1, 0, 50),
            'ai_confidence' => null,
            'ai_reasoning' => null,
        ];
    }
}
