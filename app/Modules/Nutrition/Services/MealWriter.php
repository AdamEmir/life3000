<?php

namespace App\Modules\Nutrition\Services;

use App\Models\User;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Nutrition\Data\MealInput;
use App\Modules\Nutrition\Models\Meal;
use Carbon\CarbonImmutable;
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
            ]);

            if ($meal->wasRecentlyCreated) {
                $this->addItems($meal, $input);
                $this->claimDraft($user, $meal, $input);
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

    /**
     * Take over the AI draft in one conditional UPDATE: only the save that flips consumed_at from null gets the
     * draft's photo, so two saves (even concurrent ones) can never share a photo file.
     */
    private function claimDraft(User $user, Meal $meal, MealInput $input): void
    {
        if ($input->draftId === null) {
            return;
        }

        $claimed = LlmDraft::query()
            ->whereKey($input->draftId)
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => CarbonImmutable::now()]);

        if ($claimed === 1 && $input->photoPath !== null) {
            $meal->update(['photo_path' => $input->photoPath]);
        }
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
                'sugar_g' => $item->sugarG,
                'added_sugar_g' => $item->addedSugarG,
                'fibre_g' => $item->fibreG,
                'sodium_mg' => $item->sodiumMg,
                'ai_confidence' => $item->aiConfidence,
                'ai_reasoning' => $item->aiReasoning?->toArray(),
            ]);
        }
    }
}
