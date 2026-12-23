<?php

namespace App\Modules\Admin\Data;

/**
 * The calls of one AI task over the chosen period.
 */
final readonly class AiTaskUsageData
{
    /**
     * @param  string  $task  The llm_requests.task value
     * @param  string  $label  Translation key for the task's name
     * @param  array<string, int>  $failures  Failed calls per status
     */
    public function __construct(
        public string $task,
        public string $label,
        public int $calls,
        public int $ok,
        public array $failures,
        public ?int $medianMs,
        public ?int $p90Ms,
        public ?int $avgTokensOut,
    ) {}
}
