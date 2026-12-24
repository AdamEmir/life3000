<?php

namespace App\Modules\Admin\Data;

/**
 * One row of the "last calls" table. Carries no prompt, image or answer: the log never stores them.
 */
final readonly class AiCallData
{
    /**
     * @param  string  $at  ISO 8601
     * @param  string  $status  "ok" or an LlmFailure value
     */
    public function __construct(
        public string $at,
        public string $task,
        public string $model,
        public int $ms,
        public ?int $tokensIn,
        public ?int $tokensOut,
        public string $status,
        public ?int $userId,
    ) {}
}
