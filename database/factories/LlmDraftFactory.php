<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Models\LlmDraft;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LlmDraft>
 */
class LlmDraftFactory extends Factory
{
    /**
     * Default state: a meal-text estimate just queued.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'task' => LlmTask::MealText,
            'status' => LlmDraftStatus::Pending,
            'input_text' => '2 roti canai and teh tarik',
            'started_at' => now(),
        ];
    }
}
