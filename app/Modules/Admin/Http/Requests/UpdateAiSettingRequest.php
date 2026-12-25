<?php

namespace App\Modules\Admin\Http\Requests;

use App\Modules\Admin\Settings\AiSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates saving one AI setting: the key must be a known one. The value is checked by AiSettings::set against the
 * key's own rules, so they live in one place.
 */
class UpdateAiSettingRequest extends FormRequest
{
    /**
     * Access is decided by the EnsureAdmin middleware on the route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['key' => ['required', 'string', Rule::in(array_keys(AiSettings::KEYS))]];
    }
}
