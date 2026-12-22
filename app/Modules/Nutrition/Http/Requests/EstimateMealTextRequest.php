<?php

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Llm\Services\LlmDrafts;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the free-text description of a meal sent for an AI estimate.
 */
class EstimateMealTextRequest extends FormRequest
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
     * Trim the text and collapse runs of whitespace.
     */
    protected function prepareForValidation(): void
    {
        $text = $this->input('text');

        if (is_string($text)) {
            $this->merge(['text' => trim((string) preg_replace('/\s+/u', ' ', $text))]);
        }
    }

    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return ['text' => ['required', 'string', 'min:2', 'max:1000']];
    }
}
