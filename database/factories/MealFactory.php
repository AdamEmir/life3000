<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Nutrition\Enums\MealSource;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Models\Meal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meal>
 */
class MealFactory extends Factory
{
    /**
     * Default state: a manual meal on a random recent day, without foods.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'eaten_on' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'meal_type' => fake()->randomElement(MealType::cases()),
            'source' => MealSource::Manual,
            'notes' => null,
            'client_key' => fake()->uuid(),
        ];
    }
}
