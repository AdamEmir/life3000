<?php

namespace App\Modules\Admin\Data;

/**
 * One failed queue job on the health page: its display name and the first error line only, never the payload (it can
 * hold user data).
 */
final readonly class FailedJobData
{
    /**
     * @param  string  $job  The payload's displayName
     * @param  string  $failedAt  ISO 8601
     * @param  string  $error  First line of the exception, cut to 200 characters
     */
    public function __construct(
        public string $uuid,
        public string $job,
        public string $queue,
        public string $failedAt,
        public string $error,
    ) {}
}
