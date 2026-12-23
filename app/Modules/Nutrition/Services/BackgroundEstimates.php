<?php

namespace App\Modules\Nutrition\Services;

use App\Models\User;
use App\Modules\Llm\Data\FoodReasoning;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Services\LlmDrafts;
use App\Modules\Nutrition\Data\BackgroundEstimateData;
use App\Modules\Nutrition\Data\MealInput;
use App\Modules\Nutrition\Data\MealItemInput;
use App\Modules\Nutrition\Enums\MealSource;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Models\Meal;
use Carbon\CarbonImmutable;

/**
 * Meal estimates that go on after the "Log food" sheet is closed: the meal is saved by itself as soon as the AI
 * answers, to the day and meal the sheet showed.
 *
 * Closing the sheet keeps the draft (keep), storing the meal, the day and the sheet's client key in the draft's
 * context under `background`. Whichever comes second, keep or the job finishing (LlmDraftReady), saves the meal; the
 * client key makes it one meal however often that runs, and MealWriter's claim hands the photo over once.
 */
class BackgroundEstimates
{
    /** The tasks whose drafts can be kept: a typed or photographed meal, never a fix. */
    public const array TASKS = [LlmTask::MealText, LlmTask::MealPhoto];

    public function __construct(private readonly MealWriter $writer, private readonly LlmDrafts $drafts) {}

    /**
     * Keep a draft going after its sheet closed, then save it at once when it is already ready.
     */
    public function keep(LlmDraft $draft, MealType $mealType, string $eatenOn, string $clientKey): ?Meal
    {
        $draft->update(['context' => [
            ...($draft->context ?? []),
            'background' => ['meal_type' => $mealType->value, 'eaten_on' => $eatenOn, 'client_key' => $clientKey],
        ]]);

        return $this->saveIfReady($draft->fresh() ?? $draft);
    }

    /**
     * Save a kept draft as a meal when it is ready and not yet taken; null when there is nothing to save.
     */
    public function saveIfReady(LlmDraft $draft): ?Meal
    {
        $kept = $draft->context['background'] ?? null;

        if (! is_array($kept) || $draft->status !== LlmDraftStatus::Ready || $draft->consumed_at !== null
            || ! in_array($draft->task, self::TASKS, true)) {
            return null;
        }

        $items = $this->items($draft->result['foods'] ?? null);

        if ($items === []) {
            return null;
        }

        return $this->writer->create($draft->user, new MealInput(
            (string) $kept['client_key'],
            (string) $kept['eaten_on'],
            MealType::from((string) $kept['meal_type']),
            null,
            $draft->task === LlmTask::MealPhoto ? MealSource::PhotoAi : MealSource::TextAi,
            $items,
            $draft->photo_path,
            $draft->id,
        ));
    }

    /**
     * The user's kept estimates for a day that have no meal yet, running or failed, oldest first. A draft stuck
     * pending past the stale limit is reported failed (timeout).
     *
     * @return list<BackgroundEstimateData>
     */
    public function forDay(User $user, CarbonImmutable $date): array
    {
        return array_values($user->llmDrafts()
            ->whereIn('task', array_map(fn (LlmTask $task) => $task->value, self::TASKS))
            ->whereIn('status', [LlmDraftStatus::Pending->value, LlmDraftStatus::Failed->value])
            ->whereNull('consumed_at')
            ->where('context->background->eaten_on', $date->toDateString())
            ->orderBy('started_at')
            ->get()
            ->map(fn (LlmDraft $draft) => BackgroundEstimateData::fromDraft($this->drafts->refresh($draft, CarbonImmutable::now())))
            ->all());
    }

    /**
     * The estimate's foods as meal items (the server already clamped them to the meal ranges).
     *
     * @return list<MealItemInput>
     */
    private function items(mixed $foods): array
    {
        if (! is_array($foods)) {
            return [];
        }

        $items = [];

        foreach (array_slice($foods, 0, 30) as $food) {
            if (! is_array($food) || ! is_string($food['name'] ?? null) || $food['name'] === '') {
                continue;
            }

            $items[] = new MealItemInput(
                $food['name'],
                (string) ($food['quantity'] ?? 1),
                isset($food['unit']) && $food['unit'] !== '' ? (string) $food['unit'] : null,
                (int) ($food['kcal'] ?? 0),
                (string) ($food['proteinG'] ?? 0),
                (string) ($food['carbsG'] ?? 0),
                (string) ($food['fatG'] ?? 0),
                isset($food['sugarG']) ? (string) $food['sugarG'] : null,
                isset($food['addedSugarG']) ? (string) $food['addedSugarG'] : null,
                isset($food['fibreG']) ? (string) $food['fibreG'] : null,
                isset($food['sodiumMg']) ? (int) $food['sodiumMg'] : null,
                isset($food['confidence']) ? (string) $food['confidence'] : null,
                FoodReasoning::fromArray($food['reasoning'] ?? null),
            );
        }

        return $items;
    }
}
