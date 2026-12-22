<?php

namespace App\Modules\Llm\Data;

/**
 * A usable answer from the LLM.
 */
final readonly class LlmResponse
{
    /**
     * @param  string  $content  The non-blank answer text
     * @param  string  $model  The model that answered
     * @param  int|null  $tokensIn  Prompt tokens, when reported
     * @param  int|null  $tokensOut  Completion tokens, when reported
     */
    public function __construct(
        public string $content,
        public string $model,
        public ?int $tokensIn,
        public ?int $tokensOut,
    ) {}
}
