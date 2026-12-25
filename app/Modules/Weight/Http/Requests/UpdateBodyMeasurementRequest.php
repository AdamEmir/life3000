<?php

namespace App\Modules\Weight\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Validates an edit of an existing day's measurements.
 *
 * Same rules as creating, plus: the row may not move onto a day that already has
 * another of the user's rows (422 on measured_on, not a 500 from the unique index).
 */
class UpdateBodyMeasurementRequest extends StoreBodyMeasurementRequest
{
    /**
     * 404 (not a validation error) when the row is not the user's, before any rule runs.
     */
    public function authorize(): bool
    {
        $this->user()->bodyMeasurements()->findOrFail((int) $this->route('measurement'));

        return true;
    }

    /**
     * Store rules plus a per-user uniqueness check ignoring the row being edited.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['measured_on'][] = Rule::unique('body_measurements', 'measured_on')
            ->where('user_id', $this->user()->id)
            ->ignore((int) $this->route('measurement'));

        return $rules;
    }

    /**
     * Friendly message for moving onto an occupied day.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['measured_on.unique' => __('You already have measurements for that day.')];
    }
}
