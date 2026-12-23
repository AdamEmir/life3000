<?php

namespace App\Modules\Llm\Clients;

use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Data\LlmOptions;
use App\Modules\Llm\Data\LlmResponse;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Exceptions\LlmException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Talks to an OpenAI-compatible /chat/completions endpoint (vLLM) with optional HTTP basic auth.
 *
 * Errors carry a failure code and status only; never the URL, credentials, prompt, image or response body.
 */
final class OpenAiCompatibleClient implements LlmClient
{
    /**
     * @param  string  $baseUrl  Provider base URL, already ending in /v1
     * @param  string|null  $username  Basic-auth user; no auth header when empty
     * @param  string|null  $password  Basic-auth password
     * @param  int  $timeoutMs  Request timeout in milliseconds
     */
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $username,
        private readonly ?string $password,
        private readonly int $timeoutMs,
    ) {}

    /**
     * Send the messages in JSON-object mode and return the answer.
     *
     * @param  list<LlmMessage>  $messages
     *
     * @throws LlmException
     */
    public function chat(array $messages, LlmOptions $options): LlmResponse
    {
        $request = Http::acceptJson()
            ->timeout((int) ceil($this->timeoutMs / 1000))
            ->connectTimeout(10);

        if ($this->username !== null && $this->username !== '') {
            $request = $request->withBasicAuth($this->username, (string) $this->password);
        }

        try {
            $response = $request->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                'model' => $options->model,
                'messages' => array_map(fn (LlmMessage $message) => $message->toOpenAi(), $messages),
                'max_tokens' => $options->maxTokens,
                'temperature' => $options->temperature,
                'response_format' => ['type' => 'json_object'],
                // Only when set: without it the model thinks at its own default level.
                ...($options->reasoningEffort === null ? [] : ['reasoning_effort' => $options->reasoningEffort]),
            ]);
        } catch (ConnectionException $e) {
            $timedOut = str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), 'cURL error 28');

            throw LlmException::of($timedOut ? LlmFailure::Timeout : LlmFailure::Unavailable);
        } catch (Throwable) {
            // Raw transport errors can carry the URL or credentials; drop them, never chain.
            throw LlmException::of(LlmFailure::Unavailable);
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw LlmException::of(LlmFailure::Unauthorized, $response->status());
        }

        if (! $response->successful()) {
            throw LlmException::of(LlmFailure::Unavailable, $response->status());
        }

        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw LlmException::of(LlmFailure::EmptyContent, $response->status());
        }

        $model = $response->json('model');
        $tokensIn = $response->json('usage.prompt_tokens');
        $tokensOut = $response->json('usage.completion_tokens');

        return new LlmResponse(
            $content,
            is_string($model) ? $model : $options->model,
            is_int($tokensIn) ? $tokensIn : null,
            is_int($tokensOut) ? $tokensOut : null,
        );
    }
}
