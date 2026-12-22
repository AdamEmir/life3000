<?php

namespace App\Modules\Vehicles\Http\Requests;

use App\Concerns\NormalisesInteger;
use App\Modules\Vehicles\Rules\UniqueServiceTypeName;
use Illuminate\Contracts\Validation\ValidationRule;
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
     * Names may not repeat a catalogue name or one of the user's own types, ignoring case; intervals are optional.
     *
     * @return array<string, list<string|ValidationRule|Unique>>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'bail', 'required', 'string', 'max:60',
                new UniqueServiceTypeName($this->user()),
                Rule::unique('service_types', 'name')->where('user_id', $this->user()->id),
            ],
            'default_interval_km' => ['nullable', 'integer', 'between:500,200000'],
            'default_interval_months' => ['nullable', 'integer', 'between:1,120'],
        ];
    }
}
