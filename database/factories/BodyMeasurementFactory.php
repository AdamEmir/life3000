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
    /** Counts the rows made, so two readings never land on the same day. */
    private static int $made = 0;

    /**
     * Default state: a plausible waist, each row a day earlier than the last, counted back from now.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'measured_on' => now()->subDays(self::$made++)->toDateString(),
            'waist_cm' => fake()->randomFloat(1, 70, 110),
        ];
    }
}
