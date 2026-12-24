<?php

use App\Modules\Admin\Settings\AiSettings;
use App\Modules\Insights\Jobs\AnswerChatJob;
use App\Modules\Insights\Jobs\GenerateWeeklyInsightJob;
use App\Modules\Llm\Clients\FakeLlmClient;
use App\Modules\Llm\Clients\LlmClient;
use App\Modules\Llm\Data\LlmOptions;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Jobs\RunLlmDraft;

it('never points tests at a real server', function () {
    expect(config('llm.driver'))->toBe('fake')
        ->and(app(LlmClient::class))->toBeInstanceOf(FakeLlmClient::class)
        ->and(config('llm.base_url'))->toBeNull();
});

it('uses the default model for every task', function () {
    foreach (LlmTask::cases() as $task) {
        expect($task->model())->toBe('Muse-Glimmer-1.5');
    }

    expect(config('llm.max_tokens'))->toBeGreaterThanOrEqual(4000)
        ->and(config('llm.timeout_ms'))->toBe(120000);
});

it('sends 6000 max tokens by default', function () {
    expect(config('llm.max_tokens'))->toBe(6000)
        ->and(LlmOptions::forTask(LlmTask::MealText)->maxTokens)->toBe(6000);
});

it('gives a fix the meal text model and limit', function () {
    config(['llm.models.meal_text' => 'text-model']);

    expect(LlmTask::RefineMeal->hourlyLimit())->toBe(30)
        ->and(LlmTask::RefineMeal->model())->toBe('text-model')
        ->and(LlmTask::RefineMeal->settingsKey())->toBe('meal_text')
        ->and(LlmTask::MealPhoto->settingsKey())->toBe('meal_photo')
        ->and(LlmTask::RefineMeal->photoFolder())->toBeNull();
});

it('gives insights and chat their own model and limit', function () {
    expect(config('llm.models.weekly_insight'))->toBe('Muse-Glimmer-1.5')
        ->and(config('llm.models.chat'))->toBe('Muse-Glimmer-1.5')
        ->and(LlmTask::WeeklyInsight->hourlyLimit())->toBe(3)
        ->and(LlmTask::WeeklyInsight->limitWindowSeconds())->toBe(86400)
        ->and(LlmTask::WeeklyInsight->settingsKey())->toBe('weekly_insight')
        ->and(LlmTask::WeeklyInsight->photoFolder())->toBeNull()
        ->and(LlmTask::Chat->hourlyLimit())->toBe(30)
        ->and(LlmTask::Chat->limitWindowSeconds())->toBe(3600)
        ->and(LlmTask::Chat->settingsKey())->toBe('chat')
        ->and(LlmTask::Chat->photoFolder())->toBeNull()
        ->and(LlmTask::MealText->limitWindowSeconds())->toBe(3600)
        ->and(LlmTask::RefineMeal->limitWindowSeconds())->toBe(3600);

    config(['llm.models.chat' => 'chat-model']);
    expect(LlmTask::Chat->model())->toBe('chat-model');
});

it('lets a slow AI answer finish before the queue retries it or the page gives up', function () {
    // An AI job may run 170 s: the longest client timeout an admin may set (150 s) plus 20 s.
    $jobSeconds = 170;

    foreach ([new RunLlmDraft(1), new AnswerChatJob(1), new GenerateWeeklyInsightJob(1)] as $job) {
        expect($job->timeout)->toBe($jobSeconds);
    }

    expect(AiSettings::KEYS['timeout_ms']['rules'])->toContain('max:150000')
        ->and((int) ceil(config('llm.timeout_ms') / 1000) + 20)->toBeLessThanOrEqual($jobSeconds)
        ->and(config('queue.connections.database.retry_after'))->toBeGreaterThan($jobSeconds)
        ->and(config('llm.draft_stale_after_s'))->toBeGreaterThan($jobSeconds)
        ->and(config('insights.chat_stale_after_s'))->toBeGreaterThan($jobSeconds)
        ->and(config('insights.insight_stale_after_s'))->toBeGreaterThan($jobSeconds);
});

it('clamps the .env AI timeout to the longest an AI job lets finish', function (string $env, int $expected) {
    // phpunit.xml pins this key in $_SERVER, which Laravel reads first.
    $original = $_SERVER['OLLAMA_TIMEOUT_MS'] ?? null;
    $_SERVER['OLLAMA_TIMEOUT_MS'] = $env;

    try {
        expect((require config_path('llm.php'))['timeout_ms'])->toBe($expected);
    } finally {
        $_SERVER['OLLAMA_TIMEOUT_MS'] = $original;
    }
})->with([['300000', 150000], ['45000', 45000]]);
