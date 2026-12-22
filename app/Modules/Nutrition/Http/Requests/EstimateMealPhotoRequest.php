<?php

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Llm\Services\LlmDrafts;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the photo of a meal sent for an AI estimate (JPEG, PNG or WebP, up to 5 MB).
 */
class EstimateMealPhotoRequest extends FormRequest
{
    /**
     * Only offered while an AI provider is configured.
     */
    public function authorize(): bool
    {
        return app(LlmDrafts::class)->available();
    }

    /**
     * Without a provider the endpoint does not exist: 404, before any validation.
     */
    protected function failedAuthorization(): never
    {
        abort(404);
    }

    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return ['photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']];
    }
}
