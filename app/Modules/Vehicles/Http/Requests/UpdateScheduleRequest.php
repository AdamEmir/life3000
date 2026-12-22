<?php

namespace App\Modules\Vehicles\Http\Requests;

use App\Concerns\NormalisesInteger;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a car's interval for one service: km, months, or both.
 */
class UpdateScheduleRequest extends FormRequest
{
    use NormalisesInteger;

    /**
     * Any authenticated user may change their own cars' schedules.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept "5,000" for the km interval.
     */
    protected function prepareForValidation(): void
    {
        $this->normaliseInteger(['interval_km']);
    }

    /**
     * At least one interval is required.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'interval_km' => ['nullable', 'required_without:interval_months', 'integer', 'between:500,200000'],
            'interval_months' => ['nullable', 'required_without:interval_km', 'integer', 'between:1,120'],
        ];
    }
}
