<?php

namespace App\Modules\Admin\Data;

/**
 * One recent failed web push: the push service host, status and scrubbed reason. No endpoint path and no keys.
 */
final readonly class PushFailureData
{
    /**
     * @param  string  $at  ISO 8601
     */
    public function __construct(
        public string $at,
        public ?string $host,
        public ?int $status,
        public bool $expired,
        public string $reason,
    ) {}
}
