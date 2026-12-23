<?php

namespace App\Http\Requests\Settings;

use App\Enums\Locale;
use App\Support\TimeZoneName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the language and time zone settings form.
 */
class PreferencesUpdateRequest extends FormRequest
{
    /**
     * Store the current IANA name for a legacy zone the browser listed (Asia/Calcutta → Asia/Kolkata), so the
     * value is valid on every server. An unknown name is left as sent and fails validation.
     */
    protected function prepareForValidation(): void
    {
        $timezone = $this->input('timezone');
        $canonical = is_string($timezone) ? TimeZoneName::canonical($timezone) : null;

        if ($canonical !== null) {
            $this->merge(['timezone' => $canonical]);
        }
    }

    /**
     * Validation rules: a supported language and a current IANA time zone.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'locale' => ['required', Rule::enum(Locale::class)],
            'timezone' => ['required', 'timezone:all'],
        ];
    }
}
