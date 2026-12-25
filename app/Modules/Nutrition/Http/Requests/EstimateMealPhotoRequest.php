<?php

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Llm\Services\LlmDrafts;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the photo of a meal sent for an AI estimate (JPEG, PNG or WebP, up to 5 MB), with an optional note the
 * user typed to help the AI ("half the rice", "2 pieces of chicken"): spaces squeezed, at most 1000 characters,
 * blank means none.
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
     * Squeeze the note's spaces; a blank note is no note.
     */
    protected function prepareForValidation(): void
    {
        $text = $this->input('text');

        if (is_string($text)) {
            $squeezed = trim((string) preg_replace('/\s+/u', ' ', $text));
            $this->merge(['text' => $squeezed === '' ? null : $squeezed]);
        }
    }

    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
            'text' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * The note typed with the photo, or null.
     */
    public function note(): ?string
    {
        $text = $this->validated('text');

        return is_string($text) ? $text : null;
    }
}
