<?php

namespace Database\Factories;

use App\Modules\Vehicles\Models\OdometerReading;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OdometerReading>
 */
class OdometerReadingFactory extends Factory
{
    /**
     * Default state: a reading on a random recent day.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'read_on' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'km' => fake()->numberBetween(1000, 150000),
        ];
    }
}
