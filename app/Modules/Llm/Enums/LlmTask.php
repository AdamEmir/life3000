<?php

namespace App\Modules\Llm\Enums;

/**
 * What an LLM call is for; decides its model, call limit, limit window and photo folder.
 *
 * A fix of a meal estimate (refine_meal) uses the meal text model and counts against the meal text limit.
 * The weekly insight and the chat are not drafts: RunLlmDraft never runs them.
 */
enum LlmTask: string
{
    case MealText = 'meal_text';
    case MealPhoto = 'meal_photo';
    case ServiceReceipt = 'service_receipt';
    case RefineMeal = 'refine_meal';
    case WeeklyInsight = 'weekly_insight';
    case Chat = 'chat';

    /**
     * The key of this task's model, limit and limit window under llm.models, llm.limits and llm.limit_windows.
     */
    public function settingsKey(): string
    {
        return $this === self::RefineMeal ? self::MealText->value : $this->value;
    }

    /**
     * The model name configured for this task.
     */
    public function model(): string
    {
        return (string) config("llm.models.{$this->settingsKey()}");
    }

    /**
     * How many calls one user may start per limit window.
     */
    public function hourlyLimit(): int
    {
        return (int) config("llm.limits.{$this->settingsKey()}");
    }

    /**
     * Seconds the limit counts calls over: llm.limit_windows, else one hour.
     */
    public function limitWindowSeconds(): int
    {
        return (int) config("llm.limit_windows.{$this->settingsKey()}", 3600);
    }

    /**
     * The folder under users/{id}/ that holds this task's photos, null when the task has none.
     */
    public function photoFolder(): ?string
    {
        return match ($this) {
            self::MealText, self::RefineMeal, self::WeeklyInsight, self::Chat => null,
            self::MealPhoto => 'meals',
            self::ServiceReceipt => 'receipts',
        };
    }
}
