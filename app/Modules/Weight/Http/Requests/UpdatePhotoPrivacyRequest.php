<?php

namespace App\Modules\Weight\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the "hide progress photos" setting.
 */
class UpdatePhotoPrivacyRequest extends FormRequest
{
    /**
     * Any authenticated user may change their own setting.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A required boolean.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['hide_progress_photos' => ['required', 'boolean']];
    }
}
