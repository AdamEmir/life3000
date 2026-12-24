<?php

namespace App\Modules\Admin\Data;

/**
 * Everything the admin app health page shows.
 */
final readonly class AppHealthData
{
    /**
     * @param  list<FailedJobData>  $failed  Newest first, at most 50
     * @param  list<PushFailureData>  $pushRecent  The last 20
     * @param  list<array{command: string, lastRunAt: ?string, late: bool}>  $schedule
     */
    public function __construct(
        public int $queueWaiting,
        public ?int $oldestWaitingSeconds,
        public int $failedJobs,
        public array $failed,
        public int $pushFailures24h,
        public int $pushFailures7d,
        public array $pushRecent,
        public array $schedule,
    ) {}
}
