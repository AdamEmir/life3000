<?php

namespace App\Modules\Llm\Enums;

/**
 * What an LLM call is for; decides its model, hourly limit and photo folder.
 */
enum LlmTask: string
{
    case MealText = 'meal_text';
    case MealPhoto = 'meal_photo';
    case ServiceReceipt = 'service_receipt';

    /**
     * The model name configured for this task.
     */
    public function model(): string
    {
        return (string) config("llm.models.{$this->value}");
    }

    /**
     * How many calls one user may start per rolling hour.
     */
    public function hourlyLimit(): int
    {
        return (int) config("llm.limits.{$this->value}");
    }

    /**
     * The folder under users/{id}/ that holds this task's photos, null when the task has none.
     */
    public function photoFolder(): ?string
    {
        return match ($this) {
            self::MealText => null,
            self::MealPhoto => 'meals',
            self::ServiceReceipt => 'receipts',
        };
    }
}
