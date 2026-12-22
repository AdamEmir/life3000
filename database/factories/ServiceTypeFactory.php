<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Vehicles\Models\ServiceType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceType>
 */
class ServiceTypeFactory extends Factory
{
    /**
     * Default state: a user's own service type with a yearly interval.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->words(2, true),
            'default_interval_km' => null,
            'default_interval_months' => 12,
        ];
    }
}
