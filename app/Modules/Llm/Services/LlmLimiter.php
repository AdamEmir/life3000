<?php

namespace App\Modules\Llm\Services;

use App\Models\User;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Counts a user's LLM calls per task against the task's limit and window (a fix shares the meal text limit).
 */
class LlmLimiter
{
    /**
     * Count one call against the user's limit for the task. A limit of 0 blocks the task outright (the rate limiter
     * alone would let the first call through, as it has no window running yet).
     *
     * @throws LlmRateLimited When the limit of the window is used up, or the limit is 0 (then a whole window)
     */
    public function hit(User $user, LlmTask $task): void
    {
        if ($task->hourlyLimit() <= 0) {
            throw new LlmRateLimited($task->limitWindowSeconds());
        }

        $key = "llm:{$task->settingsKey()}:{$user->id}";

        if (! RateLimiter::attempt($key, $task->hourlyLimit(), fn (): bool => true, $task->limitWindowSeconds())) {
            throw new LlmRateLimited(RateLimiter::availableIn($key));
        }
    }
}
