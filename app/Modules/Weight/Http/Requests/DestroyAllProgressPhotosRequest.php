<?php

namespace App\Modules\Weight\Http\Requests;

use App\Concerns\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Deleting every progress photo needs the current password.
 */
class DestroyAllProgressPhotosRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Any authenticated user may delete their own photos.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The current password.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return ['password' => $this->currentPasswordRules()];
    }
}
