<?php

use App\Modules\Llm\Clients\FakeLlmClient;
use App\Modules\Llm\Clients\LlmClient;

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
