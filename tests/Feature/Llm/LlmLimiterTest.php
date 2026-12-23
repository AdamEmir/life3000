<?php

use App\Models\User;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use App\Modules\Llm\Services\LlmLimiter;

function limitedIn(callable $hit): ?int
{
    try {
        $hit();
    } catch (LlmRateLimited $e) {
        return $e->availableIn;
    }

    return null;
}

it('limits per task and window', function () {
    config(['llm.limits.chat' => 2]);
    $limiter = app(LlmLimiter::class);
    $user = User::factory()->create();
    $other = User::factory()->create();

    $limiter->hit($user, LlmTask::Chat);
    $limiter->hit($user, LlmTask::Chat);
    $chatWait = limitedIn(fn () => $limiter->hit($user, LlmTask::Chat));

    expect($chatWait)->not->toBeNull()
        ->and($chatWait)->toBeLessThanOrEqual(3600)
        ->and(limitedIn(fn () => $limiter->hit($other, LlmTask::Chat)))->toBeNull();

    foreach (range(1, 3) as $i) {
        $limiter->hit($user, LlmTask::WeeklyInsight);
    }
    $insightWait = limitedIn(fn () => $limiter->hit($user, LlmTask::WeeklyInsight));

    expect($insightWait)->toBeGreaterThan(3600)
        ->and(limitedIn(fn () => $limiter->hit($other, LlmTask::WeeklyInsight)))->toBeNull();

    $this->travel(2)->hours();
    expect(limitedIn(fn () => $limiter->hit($user, LlmTask::Chat)))->toBeNull()
        ->and(limitedIn(fn () => $limiter->hit($user, LlmTask::WeeklyInsight)))->not->toBeNull();

    $this->travel(23)->hours();
    expect(limitedIn(fn () => $limiter->hit($user, LlmTask::WeeklyInsight)))->toBeNull();
});

it('shares the meal text limit with a fix', function () {
    config(['llm.limits.meal_text' => 1]);
    $user = User::factory()->create();

    app(LlmLimiter::class)->hit($user, LlmTask::MealText);

    expect(limitedIn(fn () => app(LlmLimiter::class)->hit($user, LlmTask::RefineMeal)))->not->toBeNull();
});

it('blocks every call of a task whose limit is 0', function () {
    config(['llm.limits.chat' => 0]);
    $user = User::factory()->create();

    expect(limitedIn(fn () => app(LlmLimiter::class)->hit($user, LlmTask::Chat)))->toBe(3600);
});
