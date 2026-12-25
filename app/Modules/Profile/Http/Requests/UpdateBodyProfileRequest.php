<?php

namespace App\Modules\Profile\Http\Requests;

use App\Concerns\NormalisesDecimalComma;
use App\Modules\Profile\Enums\ActivityLevel;
use App\Modules\Profile\Enums\Goal;
use App\Modules\Profile\Enums\Sex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the body profile form (stats, optional current weight, optional typed targets).
 */
class UpdateBodyProfileRequest extends FormRequest
{
    use NormalisesDecimalComma;

    /**
     * Any authenticated user may edit their own profile.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept a decimal comma in the weight fields.
     */
    protected function prepareForValidation(): void
    {
        $this->normaliseDecimalComma(['current_weight_kg', 'goal_weight_kg']);
    }

    /**
     * Rules; the minimum age of 13 is judged against the user's own today.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $latestBirthDate = $this->user()->today()->subYears(13)->toDateString();

        return [
            'height_cm' => ['required', 'integer', 'between:100,250'],
            'sex' => ['required', Rule::enum(Sex::class)],
            'birth_date' => ['required', 'date', 'after:1900-01-01', 'before_or_equal:'.$latestBirthDate],
            'activity_level' => ['required', Rule::enum(ActivityLevel::class)],
            'goal' => ['required', Rule::enum(Goal::class)],
            'goal_weight_kg' => ['nullable', 'numeric', 'between:20,400'],
            'current_weight_kg' => ['nullable', 'numeric', 'between:20,400'],
            'target_kcal' => ['nullable', 'integer', 'between:800,6000'],
            'target_protein_g' => ['nullable', 'integer', 'between:0,600'],
            'target_carbs_g' => ['nullable', 'integer', 'between:0,600'],
            'target_fat_g' => ['nullable', 'integer', 'between:0,600'],
            'water_goal_ml' => ['nullable', 'integer', 'between:500,6000', 'multiple_of:250'],
        ];
    }
}
