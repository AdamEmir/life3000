<?php

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Llm\Services\LlmDrafts;
use App\Modules\Nutrition\Enums\MealType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Validates where a meal estimate is saved once its "Log food" sheet is closed: the meal, the day and the sheet's
 * client key (the same rules as a Save).
 */
class KeepEstimateRequest extends FormRequest
{
    /**
     * Only offered while an AI provider is configured.
     */
    public function authorize(): bool
    {
        return app(LlmDrafts::class)->available();
    }

    /**
     * Without a provider the endpoint does not exist: 404, before any validation.
     */
    protected function failedAuthorization(): never
    {
        abort(404);
    }

    /**
     * @return array<string, list<string|ValidationRule|Enum>>
     */
    public function rules(): array
    {
        return [
            'meal_type' => ['required', Rule::enum(MealType::class)],
            'eaten_on' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01',
                'before_or_equal:'.$this->user()->today()->toDateString(),
            ],
            'client_key' => ['required', 'uuid'],
        ];
    }
}
