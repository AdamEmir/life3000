<?php

namespace App\Modules\Nutrition\Services;

use App\Models\User;
use App\Modules\Nutrition\Data\MealInput;
use App\Modules\Nutrition\Models\Meal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Saves a meal with its foods. Used by the food page (manual) and, from M5, by the AI estimates once reviewed.
 */
class MealWriter
{
    /**
     * Log a meal with its foods, once per client key: a retried Save returns the meal it already made, unchanged.
     *
     * createOrFirst() runs the insert in a savepoint, so a duplicate key does not abort the surrounding Postgres
     * transaction. Foods are added only when the meal was just created. One transaction.
     */
    public function create(User $user, MealInput $input): Meal
    {
        return DB::transaction(function () use ($user, $input) {
            // The request always sends a key; a caller without one gets a fresh key (a Save that is not idempotent).
            $meal = $user->meals()->createOrFirst(['client_key' => $input->clientKey ?? (string) Str::uuid()], [
                'eaten_on' => $input->eatenOn,
                'meal_type' => $input->mealType,
                'notes' => $input->notes,
                'source' => $input->source,
                'photo_path' => $input->photoPath,
            ]);

            if ($meal->wasRecentlyCreated) {
                $this->addItems($meal, $input);
            }

            return $meal;
        });
    }

    /**
     * Change a meal's date, type and notes and replace its foods; its source, photo and client key never change.
     * One transaction.
     */
    public function update(Meal $meal, MealInput $input): Meal
    {
        return DB::transaction(function () use ($meal, $input) {
            $meal->update([
                'eaten_on' => $input->eatenOn,
                'meal_type' => $input->mealType,
                'notes' => $input->notes,
            ]);

            $meal->items()->delete();
            $this->addItems($meal, $input);

            return $meal;
        });
    }

    private function addItems(Meal $meal, MealInput $input): void
    {
        foreach ($input->items as $item) {
            $meal->items()->create([
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit' => $item->unit,
                'kcal' => $item->kcal,
                'protein_g' => $item->proteinG,
                'carbs_g' => $item->carbsG,
                'fat_g' => $item->fatG,
                'ai_confidence' => $item->aiConfidence,
            ]);
        }
    }
}
