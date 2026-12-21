<?php

namespace App\Http\Requests\Settings;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreferencesUpdateRequest extends FormRequest
{
    /**
     * Validation rules: a supported language and an IANA time zone.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'locale' => ['required', Rule::enum(Locale::class)],
            'timezone' => ['required', 'timezone:all_with_bc'],
        ];
    }
}
