<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Models\LlmRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LlmRequest>
 */
class LlmRequestFactory extends Factory
{
    /**
     * Default state: a successful meal-text call.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'task' => LlmTask::MealText->value,
            'model' => 'Muse-Glimmer-1.5',
            'tokens_in' => fake()->numberBetween(200, 2000),
            'tokens_out' => fake()->numberBetween(200, 4000),
            'ms' => fake()->numberBetween(5000, 40000),
            'status' => 'ok',
        ];
    }
}
