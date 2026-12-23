<?php

namespace App\Modules\Llm\Services;

use App\Models\User;
use App\Modules\Llm\Clients\LlmClient;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Data\LlmOptions;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Models\LlmRequest;

/**
 * Runs an LLM call, logs it in llm_requests, and decodes the JSON answer.
 */
class LlmCaller
{
    public function __construct(private readonly LlmClient $client) {}

    /**
     * Call the model and return its JSON object answer; one llm_requests row is written either way.
     *
     * @param  list<LlmMessage>  $messages
     * @return array<string, mixed>
     *
     * @throws LlmException
     */
    public function json(?User $user, LlmTask $task, array $messages): array
    {
        $options = LlmOptions::forTask($task);
        $start = hrtime(true);

        try {
            $response = $this->client->chat($messages, $options);
        } catch (LlmException $e) {
            $this->log($user, $options, $options->model, null, null, $start, $e->failure->value);

            throw $e;
        }

        $data = $this->decode($response->content);

        $this->log(
            $user, $options, $response->model, $response->tokensIn, $response->tokensOut, $start,
            $data === null ? LlmFailure::InvalidJson->value : 'ok',
        );

        return $data ?? throw LlmException::of(LlmFailure::InvalidJson);
    }

    /**
     * Decode an answer that may be fenced in ``` or surrounded by prose; null unless it is a JSON object.
     *
     * @return array<string, mixed>|null
     */
    private function decode(string $content): ?array
    {
        $text = trim((string) preg_replace('/^```(?:json)?\s*/i', '', trim($content)));

        $data = $this->asObject($text);

        if ($data === null) {
            $from = strpos($text, '{');
            $to = strrpos($text, '}');

            if ($from === false || $to === false || $to < $from) {
                return null;
            }

            $data = $this->asObject(substr($text, $from, $to - $from + 1))
                ?? $this->asObject($this->closeBrackets(substr($text, $from)));
        }

        return $data;
    }

    /**
     * Repair the one slip the self-hosted model makes in long answers: a list or object closed in the wrong order
     * (`}}}` for `}}]}`) or left open at the end. Text inside strings is left alone; an answer cut off inside a
     * string is not repaired (its last value is lost), so it stays unreadable.
     */
    private function closeBrackets(string $json): string
    {
        $json = (string) preg_replace('/\s*```\s*$/', '', $json);
        $out = '';
        $open = [];
        $inString = false;
        $escaped = false;

        foreach (str_split($json) as $char) {
            if ($inString) {
                $out .= $char;
                $escaped = ! $escaped && $char === '\\';
                $inString = $escaped || $char !== '"';

                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '{' || $char === '[') {
                $open[] = $char === '{' ? '}' : ']';
            } elseif (($char === '}' || $char === ']') && in_array($char, $open, true)) {
                // Close whatever the model left open inside, then this one.
                while (($closer = array_pop($open)) !== $char) {
                    $out .= $closer;
                }
            }

            $out .= $char;
        }

        return $inString ? '' : $out.implode('', array_reverse($open));
    }

    /**
     * Decode text that must be a JSON object; null for anything else (lists, scalars, invalid JSON).
     *
     * @return array<string, mixed>|null
     */
    private function asObject(string $text): ?array
    {
        $data = json_decode($text, true);

        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            return null;
        }

        return $data;
    }

    /**
     * Write the cost-log row.
     */
    private function log(
        ?User $user,
        LlmOptions $options,
        string $model,
        ?int $tokensIn,
        ?int $tokensOut,
        int $start,
        string $status,
    ): void {
        LlmRequest::query()->create([
            'user_id' => $user?->id,
            'task' => $options->task->value,
            'model' => mb_substr($model, 0, 100),
            'tokens_in' => $tokensIn,
            'tokens_out' => $tokensOut,
            'ms' => (int) round((hrtime(true) - $start) / 1_000_000),
            'status' => $status,
        ]);
    }
}
