<?php

namespace Database\Factories;

use App\Modules\Vehicles\Enums\ServiceRecordSource;
use App\Modules\Vehicles\Models\ServiceRecord;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceRecord>
 */
class ServiceRecordFactory extends Factory
{
    /**
     * Default state: a manual record on a random recent day, without items.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'serviced_on' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'odometer_km' => fake()->numberBetween(1000, 150000),
            'workshop' => null,
            'total_cost' => null,
            'notes' => null,
            'source' => ServiceRecordSource::Manual,
        ];
    }
}
