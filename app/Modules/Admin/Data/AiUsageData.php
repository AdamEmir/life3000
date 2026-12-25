<?php

namespace App\Modules\Admin\Data;

/**
 * Everything the AI usage page shows for one period.
 */
final readonly class AiUsageData
{
    /**
     * @param  string  $period  24h, 7d or 30d
     * @param  list<AiTaskUsageData>  $tasks
     * @param  list<array{date: string, ok: int, failed: int}>  $perDay
     * @param  int  $overLimit  Calls that took longer than 60 seconds
     * @param  list<AiCallData>  $recent  The last 50 calls, newest first
     */
    public function __construct(
        public string $period,
        public array $tasks,
        public array $perDay,
        public int $overLimit,
        public array $recent,
    ) {}
}
