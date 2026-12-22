<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * Default state: a common Malaysian car.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->randomElement(['Myvi', 'Axia', 'City', 'Vios', 'Saga']),
            'make' => null,
            'model' => null,
            'year' => fake()->numberBetween(2010, 2026),
            'plate' => null,
        ];
    }
}
