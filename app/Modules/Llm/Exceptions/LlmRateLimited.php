<?php

namespace App\Modules\Llm\Exceptions;

use RuntimeException;

/**
 * The user has used up the hourly AI estimates of a task; nothing was stored or queued.
 */
class LlmRateLimited extends RuntimeException
{
    /**
     * @param  int  $availableIn  Seconds until the next estimate is allowed
     */
    public function __construct(public readonly int $availableIn)
    {
        parent::__construct('LLM hourly limit reached');
    }

    /**
     * Whole minutes until the next estimate is allowed, at least 1 (for the "Try again in :minutes min." message).
     */
    public function minutes(): int
    {
        return max(1, (int) ceil($this->availableIn / 60));
    }
}
