<?php

namespace App\Modules\Llm\Data;

use App\Modules\Llm\Enums\LlmTask;

/**
 * How one LLM call runs.
 */
final readonly class LlmOptions
{
    /**
     * @param  LlmTask  $task  What the call is for
     * @param  string  $model  The model to ask
     * @param  int  $maxTokens  Output budget (reasoning tokens count against it)
     * @param  float  $temperature  Sampling temperature
     */
    public function __construct(
        public LlmTask $task,
        public string $model,
        public int $maxTokens,
        public float $temperature,
    ) {}

    /**
     * The options configured for a task.
     */
    public static function forTask(LlmTask $task): self
    {
        return new self(
            $task,
            $task->model(),
            (int) config('llm.max_tokens'),
            (float) config('llm.temperature'),
        );
    }
}
