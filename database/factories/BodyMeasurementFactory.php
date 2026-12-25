<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Weight\Models\BodyMeasurement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BodyMeasurement>
 */
class BodyMeasurementFactory extends Factory
{
    /**
     * Default state: a plausible waist on a random recent day.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'measured_on' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'waist_cm' => fake()->randomFloat(1, 70, 110),
        ];
    }
}
