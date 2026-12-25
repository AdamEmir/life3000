<?php

namespace App\Modules\Water\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a day (?date=Y-m-d, 2000-01-01 to the user's today).
 */
class WaterDayRequest extends FormRequest
{
    /**
     * Any authenticated user may change their own water.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rules; the latest day is the user's own today.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$this->user()->today()->toDateString()],
        ];
    }
}
