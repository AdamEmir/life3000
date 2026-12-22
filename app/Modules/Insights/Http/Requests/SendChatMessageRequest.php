<?php

namespace App\Modules\Insights\Http\Requests;

use App\Modules\Insights\Services\WeeklyInsights;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a question sent to the chat over the user's own logs.
 */
class SendChatMessageRequest extends FormRequest
{
    /**
     * Only offered while an AI provider is configured.
     */
    public function authorize(): bool
    {
        return app(WeeklyInsights::class)->available();
    }

    /**
     * Without a provider the endpoint does not exist: 404, before any validation.
     */
    protected function failedAuthorization(): never
    {
        abort(404);
    }

    /**
     * Remove control characters but line breaks and tabs (the database refuses a NUL), then trim, so a question of
     * only spaces counts as empty. Text that is not valid UTF-8 becomes empty.
     */
    protected function prepareForValidation(): void
    {
        $content = $this->input('content');

        if (is_string($content)) {
            $this->merge(['content' => trim((string) preg_replace('/[^\P{Cc}\n\t]/u', '', $content))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * The validated question, trimmed.
     */
    public function question(): string
    {
        return (string) $this->validated('content');
    }
}
