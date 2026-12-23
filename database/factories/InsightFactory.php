<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Models\Insight;
use App\Modules\Llm\Enums\LlmFailure;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Insight>
 */
class InsightFactory extends Factory
{
    /**
     * Default state: the insight of the week of 14 Dec 2026, just queued, in English.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'period_start' => '2026-12-14',
            'period_end' => '2026-12-20',
            'status' => GenerationStatus::Pending,
            'locale' => 'en',
        ];
    }

    /**
     * A written insight with the given headline.
     */
    public function ready(string $headline = 'Protein was short on most days.'): static
    {
        return $this->state(fn () => [
            'status' => GenerationStatus::Ready,
            'body' => [
                'headline' => $headline,
                'observations' => [['area' => 'food', 'text' => 'You logged food on 5 of 7 days.']],
                'suggestion' => 'Add a protein food to breakfast.',
            ],
            'model' => 'Muse-Glimmer-1.5',
        ]);
    }

    /**
     * An insight whose model call failed.
     */
    public function failed(LlmFailure $failure = LlmFailure::Unavailable): static
    {
        return $this->state(fn () => ['status' => GenerationStatus::Failed, 'error' => $failure]);
    }
}
