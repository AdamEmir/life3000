<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Insights\Enums\ChatRole;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Models\ChatMessage;
use App\Modules\Llm\Enums\LlmFailure;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatMessage>
 */
class ChatMessageFactory extends Factory
{
    /**
     * Default state: a question of the user.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'role' => ChatRole::User,
            'content' => 'How was my protein this week?',
            'status' => GenerationStatus::Ready,
        ];
    }

    /**
     * A written answer of the model.
     */
    public function assistant(string $content = 'Protein averaged 82 g a day, under your 120 g target.'): static
    {
        return $this->state(fn () => ['role' => ChatRole::Assistant, 'content' => $content, 'status' => GenerationStatus::Ready]);
    }

    /**
     * An answer waiting for the model.
     */
    public function pending(): static
    {
        return $this->state(fn () => ['role' => ChatRole::Assistant, 'content' => null, 'status' => GenerationStatus::Pending]);
    }

    /**
     * An answer whose model call failed.
     */
    public function failed(LlmFailure $failure = LlmFailure::Unavailable): static
    {
        return $this->state(fn () => [
            'role' => ChatRole::Assistant, 'content' => null, 'status' => GenerationStatus::Failed, 'error' => $failure,
        ]);
    }
}
