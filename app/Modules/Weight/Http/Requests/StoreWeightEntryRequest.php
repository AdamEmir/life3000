<?php

namespace App\Modules\Weight\Http\Requests;

use App\Concerns\NormalisesDecimalComma;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a new (or same-day replacement) weight entry.
 */
class StoreWeightEntryRequest extends FormRequest
{
    use NormalisesDecimalComma;

    /**
     * Any authenticated user may log their own weight.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept a decimal comma ("72,5") by normalising it to a dot.
     */
    protected function prepareForValidation(): void
    {
        $this->normaliseDecimalComma(['weight_kg', 'body_fat_pct']);
    }

    /**
     * Rules; "not in the future" is judged against the user's own today.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'measured_on' => ['required', 'date', 'before_or_equal:'.$this->user()->today()->toDateString()],
            'weight_kg' => ['required', 'numeric', 'between:20,400'],
            'body_fat_pct' => ['nullable', 'numeric', 'between:2,75'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
