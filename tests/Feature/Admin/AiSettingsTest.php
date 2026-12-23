<?php

use App\Models\User;
use App\Modules\Admin\AdminServiceProvider;
use App\Modules\Admin\Data\AiSettingData;
use App\Modules\Admin\Models\AppSetting;
use App\Modules\Admin\Settings\AiSettings;
use App\Modules\Llm\Clients\LlmClient;
use App\Modules\Llm\Data\LlmOptions;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use App\Modules\Llm\Services\LlmDrafts;
use App\Modules\Llm\Services\LlmLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->settings = app(AiSettings::class);
});

/**
 * The setting of a key in all().
 */
function aiSetting(string $key): AiSettingData
{
    return collect(app(AiSettings::class)->all())->firstOrFail(fn (AiSettingData $s): bool => $s->key === $key);
}

it('overrides the thinking level and the model from the database', function () {
    $this->settings->set('reasoning_effort', 'low', $this->admin);
    $this->settings->set('models.meal_photo', 'x-vision', $this->admin);

    expect(LlmOptions::forTask(LlmTask::MealText)->reasoningEffort)->toBe('low')
        ->and(LlmTask::MealPhoto->model())->toBe('x-vision')
        ->and(AppSetting::query()->findOrFail('models.meal_photo')->updated_by)->toBe($this->admin->id);
});

it('turns the AI off and on', function () {
    config(['llm.driver' => 'fake']);

    $this->settings->set('enabled', false, $this->admin);
    expect(app(LlmDrafts::class)->available())->toBeFalse();

    $this->settings->clear('enabled', $this->admin);
    expect(app(LlmDrafts::class)->available())->toBeTrue()
        ->and(config('llm.driver'))->toBe('fake');

    $this->settings->set('enabled', true, $this->admin);
    expect(config('llm.driver'))->toBe('fake');
});

it('refuses to turn the AI on when .env has no driver', function () {
    config(['llm.driver' => null]);
    $settings = new AiSettings;

    try {
        $settings->set('enabled', true, $this->admin);
        $this->fail('Turning the AI on without a driver was saved.');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['value' => [__('No AI driver is set in .env.')]]);
    }

    $settings->set('enabled', false, $this->admin);
    $enabled = collect($settings->all())->firstOrFail(fn (AiSettingData $s): bool => $s->key === 'enabled');

    expect(config('llm.driver'))->toBeNull()
        ->and(AppSetting::query()->findOrFail('enabled')->value)->toBeFalse()
        ->and($enabled->value)->toBeFalse()
        ->and($enabled->envValue)->toBeFalse();
});

it('blocks a task with a limit of 0', function () {
    $this->settings->set('limits.meal_text', 0, $this->admin);

    expect(fn () => app(LlmLimiter::class)->hit($this->admin, LlmTask::MealText))->toThrow(LlmRateLimited::class);
});

it('shows where each value comes from', function () {
    $env = config('llm.models.chat');

    expect(aiSetting('models.chat')->source)->toBe('env')
        ->and(aiSetting('models.chat')->value)->toBe($env)
        ->and(aiSetting('enabled')->value)->toBeTrue();

    $this->settings->set('models.chat', $env, $this->admin);
    expect(aiSetting('models.chat')->source)->toBe('here')
        ->and(aiSetting('models.chat')->envValue)->toBe($env);

    $this->settings->set('models.chat', 'other', $this->admin);
    expect(aiSetting('models.chat')->value)->toBe('other')
        ->and(aiSetting('models.chat')->envValue)->toBe($env);

    $this->settings->clear('models.chat', $this->admin);
    expect(aiSetting('models.chat')->source)->toBe('env')
        ->and(aiSetting('models.chat')->value)->toBe($env)
        ->and(config('llm.models.chat'))->toBe($env);
});

it('stores each value with its type', function () {
    $this->settings->set('enabled', '0', $this->admin);
    $this->settings->set('limits.chat', '12', $this->admin);
    $this->settings->set('temperature', 1, $this->admin);
    $this->settings->set('reasoning_effort', null, $this->admin);

    Cache::forget(AiSettings::CACHE_KEY);

    expect(aiSetting('enabled')->value)->toBeFalse()
        ->and(aiSetting('limits.chat')->value)->toBe(12)
        ->and(aiSetting('temperature')->value)->toBe(1.0)
        ->and(aiSetting('reasoning_effort')->value)->toBeNull()
        ->and(aiSetting('reasoning_effort')->source)->toBe('here');
});

it('refuses a value out of range or an unknown key', function (string $key, mixed $value) {
    expect(fn () => $this->settings->set($key, $value, $this->admin))->toThrow(ValidationException::class);

    expect(AppSetting::query()->count())->toBe(0);
})->with([
    ['enabled', 'maybe'],
    ['reasoning_effort', 'none'],
    ['models.chat', ''],
    ['models.chat', str_repeat('m', 101)],
    ['limits.chat', -1],
    ['limits.chat', 1001],
    ['limits.chat', 1.5],
    ['timeout_ms', 9999],
    ['timeout_ms', 150001],
    ['max_tokens', 3999],
    ['max_tokens', 32001],
    ['temperature', 1.1],
    ['temperature', -0.1],
    ['base_url', 'http://example.test'],
]);

it('allows only the thinking levels the model accepts', function () {
    expect(AiSettings::KEYS['reasoning_effort']['rules'])
        ->toContain('in:'.implode(',', LlmOptions::REASONING_EFFORTS));
});

it('applies saved settings before each queued job', function () {
    $this->settings->apply();
    $client = app(LlmClient::class);

    // Another process saved the setting: the row changed and the shared cache was forgotten.
    AppSetting::query()->create(['key' => 'models.meal_text', 'value' => 'm2']);
    Cache::forget(AiSettings::CACHE_KEY);
    expect(LlmTask::MealText->model())->not->toBe('m2');

    dispatch(function () {})->onConnection('sync');

    expect(LlmTask::MealText->model())->toBe('m2')
        ->and(app(LlmClient::class))->not->toBe($client);
});

it('applies the saved settings at boot but keeps them out of the config cache', function (array $argv, bool $applied) {
    AppSetting::query()->create(['key' => 'models.chat', 'value' => 'saved']);
    Cache::forget(AiSettings::CACHE_KEY);
    $original = $_SERVER['argv'];
    $_SERVER['argv'] = ['artisan', ...$argv];

    try {
        (new AdminServiceProvider(app()))->boot();
    } finally {
        $_SERVER['argv'] = $original;
    }

    expect(config('llm.models.chat') === 'saved')->toBe($applied);
})->with([
    [['config:cache'], false],
    [['optimize'], false],
    [['--env=production', 'config:cache'], false],
    [['--env=production', 'optimize', '--force'], false],
    [['llm:smoke'], true],
    [['llm:smoke', '--text=config:cache'], true],
]);

it('keeps the .env values before the settings table exists', function () {
    Schema::drop('app_settings');
    Cache::forget(AiSettings::CACHE_KEY);
    $settings = new AiSettings;

    $settings->apply();

    expect(config('llm.driver'))->toBe('fake')
        ->and(collect($settings->all())->every(fn (AiSettingData $s): bool => $s->source === 'env'))->toBeTrue()
        ->and(Cache::has(AiSettings::CACHE_KEY))->toBeFalse();
});

it('leaves the config and the client alone when nothing changed', function () {
    $this->settings->apply();
    $client = app(LlmClient::class);
    config(['llm.models.meal_text' => 'test-model']);

    $this->settings->apply();

    expect(app(LlmClient::class))->toBe($client)
        ->and(LlmTask::MealText->model())->toBe('test-model');
});

it('logs who changed a setting but never the value', function () {
    Log::spy();

    $this->settings->set('models.chat', 'secret-model', $this->admin);

    Log::shouldHaveReceived('info')->once()->with('AI setting changed', ['key' => 'models.chat', 'by' => $this->admin->id]);
});

it('never stores or shows the connection', function () {
    config(['llm.password' => 'p4ss-'.str_repeat('x', 8), 'llm.base_url' => 'http://llm.test', 'llm.username' => 'llm-user']);
    $settings = new AiSettings;

    expect(AiSettings::KEYS)->not->toHaveKeys(['base_url', 'username', 'password']);

    $json = (string) json_encode($settings->all());
    expect($json)->not->toContain(config('llm.password'))
        ->not->toContain('http://llm.test')
        ->not->toContain('llm-user');
});
