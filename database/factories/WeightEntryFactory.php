<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Weight\Models\WeightEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeightEntry>
 */
class WeightEntryFactory extends Factory
{
    /**
     * Default state: a plausible weight on a random recent day.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'measured_on' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'weight_kg' => fake()->randomFloat(2, 55, 95),
            'body_fat_pct' => null,
            'note' => null,
        ];
    }
}
