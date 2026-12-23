<?php

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Llm\Data\FoodReasoning;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Nutrition\Data\MealInput;
use App\Modules\Nutrition\Data\MealItemInput;
use App\Modules\Nutrition\Enums\MealSource;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Models\Meal;
use App\Support\NumberInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Validates a meal and its foods, for logging and for editing.
 */
class SaveMealRequest extends FormRequest
{
    private const array DECIMAL_FIELDS = ['quantity', 'protein_g', 'carbs_g', 'fat_g', 'sugar_g', 'added_sugar_g', 'fibre_g'];

    private ?Meal $meal = null;

    private ?LlmDraft $draft = null;

    /**
     * Any authenticated user may log their own meals.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Tidy each food row: collapse spaces in the name, read "1,200" kcal and sodium and "0,5" or "1,250.5" decimals.
     */
    protected function prepareForValidation(): void
    {
        $foods = $this->input('foods');
        if (! is_array($foods)) {
            return;
        }

        foreach ($foods as $i => $food) {
            if (! is_array($food)) {
                continue;
            }

            if (is_string($food['name'] ?? null)) {
                $foods[$i]['name'] = trim((string) preg_replace('/\s+/u', ' ', $food['name']));
            }

            foreach (['kcal', 'sodium_mg'] as $field) {
                if (is_string($food[$field] ?? null)) {
                    $foods[$i][$field] = NumberInput::integer($food[$field]);
                }
            }

            foreach (self::DECIMAL_FIELDS as $field) {
                if (is_string($food[$field] ?? null)) {
                    $foods[$i][$field] = NumberInput::decimal($food[$field]);
                }
            }
        }

        $this->merge(['foods' => $foods]);
    }

    /**
     * Rules; when editing, the meal is looked up through the user first, so another user's is a 404.
     *
     * The client key is sent only when logging (it makes a retried Save idempotent). Kcal and macros are totals for
     * the quantity eaten; blank macros are saved as 0, while a blank sugar, added sugar, fibre or sodium stays unknown
     * (null).
     *
     * @return array<string, list<string|ValidationRule|Enum>>
     */
    public function rules(): array
    {
        $editing = $this->meal() !== null;

        return [
            ...($editing ? [] : ['client_key' => ['required', 'uuid']]),
            'draft_id' => $editing ? ['prohibited'] : [
                'nullable', 'integer',
                Rule::exists('llm_drafts', 'id')
                    ->where('user_id', $this->user()->id)
                    ->whereIn('task', [LlmTask::MealText->value, LlmTask::MealPhoto->value, LlmTask::RefineMeal->value])
                    ->where('status', LlmDraftStatus::Ready->value),
            ],
            'eaten_on' => [
                'required', 'date', 'after_or_equal:2000-01-01',
                'before_or_equal:'.$this->user()->today()->toDateString(),
            ],
            'meal_type' => ['required', Rule::enum(MealType::class)],
            'notes' => ['nullable', 'string', 'max:500'],
            'foods' => ['required', 'array', 'min:1', 'max:30'],
            'foods.*.name' => ['required', 'string', 'max:120'],
            'foods.*.quantity' => ['required', 'numeric', 'between:0.01,10000'],
            'foods.*.unit' => ['nullable', 'string', 'max:20'],
            'foods.*.kcal' => ['required', 'integer', 'between:0,5000'],
            'foods.*.protein_g' => ['nullable', 'numeric', 'between:0,1000'],
            'foods.*.carbs_g' => ['nullable', 'numeric', 'between:0,1000'],
            'foods.*.fat_g' => ['nullable', 'numeric', 'between:0,1000'],
            'foods.*.sugar_g' => ['nullable', 'numeric', 'between:0,1000'],
            'foods.*.added_sugar_g' => ['nullable', 'numeric', 'between:0,1000'],
            'foods.*.fibre_g' => ['nullable', 'numeric', 'between:0,1000'],
            'foods.*.sodium_mg' => ['nullable', 'integer', 'between:0,50000'],
            'foods.*.ai_confidence' => ['nullable', 'numeric', 'between:0,1'],
            'foods.*.ai_reasoning' => ['nullable', 'array:portion,grams,kcal,protein,carbs,fat,sugar,addedSugar,fibre,sodium,scale'],
            'foods.*.ai_reasoning.portion' => ['nullable', 'string', 'max:120'],
            'foods.*.ai_reasoning.grams' => ['nullable', 'integer', 'between:1,10000'],
            'foods.*.ai_reasoning.kcal' => ['nullable', 'string', 'max:200'],
            'foods.*.ai_reasoning.protein' => ['nullable', 'string', 'max:200'],
            'foods.*.ai_reasoning.carbs' => ['nullable', 'string', 'max:200'],
            'foods.*.ai_reasoning.fat' => ['nullable', 'string', 'max:200'],
            'foods.*.ai_reasoning.sugar' => ['nullable', 'string', 'max:200'],
            'foods.*.ai_reasoning.addedSugar' => ['nullable', 'string', 'max:200'],
            'foods.*.ai_reasoning.fibre' => ['nullable', 'string', 'max:200'],
            'foods.*.ai_reasoning.sodium' => ['nullable', 'string', 'max:200'],
            'foods.*.ai_reasoning.scale' => ['nullable', 'numeric', 'between:0.01,100'],
        ];
    }

    /**
     * The signed-in user's meal from the route (null when logging a new one).
     */
    public function meal(): ?Meal
    {
        $id = $this->route('meal');

        return $id === null ? null : $this->meal ??= $this->user()->meals()->findOrFail((int) $id);
    }

    /**
     * The user's ready meal estimate or fix named by draft_id, if any (validated to exist, so only the user's own).
     */
    public function draft(): ?LlmDraft
    {
        $id = $this->input('draft_id');

        if (! is_numeric($id)) {
            return null;
        }

        return $this->draft ??= $this->user()->llmDrafts()->find((int) $id);
    }

    /**
     * The validated input as a DTO for MealWriter: a text_ai / photo_ai meal when it comes from a draft, else manual.
     * A fix draft (refine_meal) of rows typed by hand saves as text_ai; it has no photo to hand over.
     *
     * The draft's photo is only offered here (MealWriter decides who gets it), and the confidences are kept only for
     * a draft or when editing an AI meal.
     */
    public function toInput(): MealInput
    {
        $draft = $this->draft();
        $keepConfidence = $draft !== null || ($this->meal() !== null && $this->meal()->source !== MealSource::Manual);

        $items = [];
        foreach ($this->array('foods') as $food) {
            $items[] = new MealItemInput(
                (string) $food['name'],
                (string) $food['quantity'],
                ($food['unit'] ?? '') === '' ? null : (string) $food['unit'],
                (int) $food['kcal'],
                self::grams($food['protein_g'] ?? null),
                self::grams($food['carbs_g'] ?? null),
                self::grams($food['fat_g'] ?? null),
                self::known($food['sugar_g'] ?? null),
                self::known($food['added_sugar_g'] ?? null),
                self::known($food['fibre_g'] ?? null),
                ($food['sodium_mg'] ?? null) === null || $food['sodium_mg'] === '' ? null : (int) $food['sodium_mg'],
                $keepConfidence && ($food['ai_confidence'] ?? '') !== '' ? (string) $food['ai_confidence'] : null,
                FoodReasoning::fromArray($food['ai_reasoning'] ?? null),
            );
        }

        return new MealInput(
            $this->meal() === null ? $this->string('client_key')->toString() : null,
            $this->string('eaten_on')->toString(),
            MealType::from($this->string('meal_type')->toString()),
            $this->filled('notes') ? $this->string('notes')->toString() : null,
            match ($draft?->task) {
                LlmTask::MealText, LlmTask::RefineMeal => MealSource::TextAi,
                LlmTask::MealPhoto => MealSource::PhotoAi,
                default => MealSource::Manual,
            },
            $items,
            $draft?->photo_path,
            $draft?->id,
        );
    }

    /**
     * A macro as a decimal string; blank is 0.
     */
    private static function grams(mixed $value): string
    {
        return $value === null || $value === '' ? '0' : (string) $value;
    }

    /**
     * A nutrient that may be unknown, as a decimal string; blank stays null (not known), unlike a macro.
     */
    private static function known(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
