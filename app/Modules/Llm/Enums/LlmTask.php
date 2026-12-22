<?php

namespace App\Modules\Llm\Enums;

/**
 * What an LLM call is for; decides its model, hourly limit and photo folder.
 *
 * A fix of a meal estimate (refine_meal) uses the meal text model and counts against the meal text limit.
 */
enum LlmTask: string
{
    case MealText = 'meal_text';
    case MealPhoto = 'meal_photo';
    case ServiceReceipt = 'service_receipt';
    case RefineMeal = 'refine_meal';

    /**
     * The key of this task's model and hourly limit under llm.models and llm.limits.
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
     * How many calls one user may start per rolling hour.
     */
    public function hourlyLimit(): int
    {
        return (int) config("llm.limits.{$this->settingsKey()}");
    }

    /**
     * The folder under users/{id}/ that holds this task's photos, null when the task has none.
     */
    public function photoFolder(): ?string
    {
        return match ($this) {
            self::MealText, self::RefineMeal => null,
            self::MealPhoto => 'meals',
            self::ServiceReceipt => 'receipts',
        };
    }
}
