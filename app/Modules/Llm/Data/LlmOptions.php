<?php

namespace App\Modules\Llm\Data;

use App\Modules\Llm\Enums\LlmTask;

/**
 * How one LLM call runs.
 */
final readonly class LlmOptions
{
    /**
     * The thinking levels that may be asked for: the ones the self-hosted model accepts (it answers 400 to any other,
     * "none" included, so thinking cannot be switched off).
     */
    public const array REASONING_EFFORTS = ['low', 'medium', 'high', 'xhigh'];

    /**
     * @param  LlmTask  $task  What the call is for
     * @param  string  $model  The model to ask
     * @param  int  $maxTokens  Output budget (reasoning tokens count against it)
     * @param  float  $temperature  Sampling temperature
     * @param  string|null  $reasoningEffort  low, medium, high or xhigh; null leaves it to the model's default
     */
    public function __construct(
        public LlmTask $task,
        public string $model,
        public int $maxTokens,
        public float $temperature,
        public ?string $reasoningEffort = null,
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
            self::reasoningEffort(config('llm.reasoning_effort')),
        );
    }

    /**
     * A configured thinking level, trimmed and lower-cased; null when unset or not one of REASONING_EFFORTS.
     */
    public static function reasoningEffort(mixed $value): ?string
    {
        $effort = is_string($value) ? strtolower(trim($value)) : '';

        return in_array($effort, self::REASONING_EFFORTS, true) ? $effort : null;
    }
}
