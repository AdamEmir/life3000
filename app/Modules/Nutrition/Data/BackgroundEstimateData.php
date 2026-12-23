<?php

namespace App\Modules\Nutrition\Data;

use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Models\LlmDraft;

/**
 * An AI estimate still running (or failed) after its sheet was closed, as the food page shows it under its meal.
 */
final readonly class BackgroundEstimateData
{
    /**
     * @param  int  $id  The draft id (for Try again and Dismiss)
     * @param  string  $mealType  A MealType value: the meal it will be saved to
     * @param  string  $status  pending or failed
     * @param  string|null  $message  The translated failure sentence when failed
     * @param  string  $startedAt  ISO 8601, when the estimate started
     */
    public function __construct(
        public int $id,
        public string $mealType,
        public string $status,
        public ?string $message,
        public string $startedAt,
    ) {}

    /**
     * Build from a draft kept in the background (its context holds `background.meal_type`).
     */
    public static function fromDraft(LlmDraft $draft): self
    {
        $failed = $draft->status === LlmDraftStatus::Failed;

        return new self(
            $draft->id,
            (string) ($draft->context['background']['meal_type'] ?? ''),
            $draft->status->value,
            $failed ? ($draft->error ?? LlmFailure::Error)->message($draft->task) : null,
            $draft->started_at->toIso8601String(),
        );
    }
}
