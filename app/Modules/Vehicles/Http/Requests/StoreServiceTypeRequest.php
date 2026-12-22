<?php

namespace App\Modules\Vehicles\Http\Requests;

use App\Concerns\NormalisesInteger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Validates a user's own service type.
 */
class StoreServiceTypeRequest extends FormRequest
{
    use NormalisesInteger;

    /**
     * Any authenticated user may add their own service types.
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
        $this->normaliseInteger(['default_interval_km']);
    }

    /**
     * Names are unique among the user's own types; intervals are optional.
     *
     * @return array<string, list<string|Unique>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('service_types', 'name')->where('user_id', $this->user()->id)],
            'default_interval_km' => ['nullable', 'integer', 'between:500,200000'],
            'default_interval_months' => ['nullable', 'integer', 'between:1,120'],
        ];
    }
}
