<?php

use App\Modules\Llm\Clients\FakeLlmClient;
use App\Modules\Llm\Clients\LlmClient;
use App\Modules\Llm\Data\LlmOptions;
use App\Modules\Llm\Enums\LlmTask;

it('never points tests at a real server', function () {
    expect(config('llm.driver'))->toBe('fake')
        ->and(app(LlmClient::class))->toBeInstanceOf(FakeLlmClient::class)
        ->and(config('llm.base_url'))->toBeNull();
});

it('uses the default model for every task', function () {
    foreach (['meal_text', 'meal_photo', 'service_receipt'] as $task) {
        expect(config("llm.models.{$task}"))->toBe('Muse-Glimmer-1.5');
    }

    expect(config('llm.max_tokens'))->toBeGreaterThanOrEqual(4000)
        ->and(config('llm.timeout_ms'))->toBe(60000);
});

it('sends 6000 max tokens by default', function () {
    expect(config('llm.max_tokens'))->toBe(6000)
        ->and(LlmOptions::forTask(LlmTask::MealText)->maxTokens)->toBe(6000);
});
