<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Water\Models\WaterLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WaterLog>
 */
class WaterLogFactory extends Factory
{
    /**
     * Default state: one glass on a random recent day.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'drunk_on' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'ml' => WaterLog::GLASS_ML,
            'client_key' => fake()->uuid(),
        ];
    }
}
