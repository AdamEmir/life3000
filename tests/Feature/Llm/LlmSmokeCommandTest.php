<?php

use App\Models\User;
use App\Modules\Admin\Settings\AiSettings;
use App\Modules\Llm\Models\LlmRequest;
use Carbon\CarbonInterface;

it('refuses without a real provider', function () {
    $this->artisan('llm:smoke', ['--text' => '2 roti canai'])
        ->expectsOutputToContain('No LLM provider configured')
        ->assertExitCode(1);
});

it('runs a task and prints its result without any connection detail', function () {
    config(['llm.driver' => 'openai']);
    fakeLlm()->respondWith('{"foods":[{"name":"Roti canai","kcal":310}]}');

    $this->artisan('llm:smoke', ['--text' => '1 roti canai'])
        ->expectsOutputToContain('meal_text')
        ->expectsOutputToContain('Roti canai')
        ->assertExitCode(0);

    expect(LlmRequest::query()->sole()->user_id)->toBeNull();
});

it('runs with the thinking level given and prints it', function () {
    config(['llm.driver' => 'openai', 'llm.reasoning_effort' => null]);
    fakeLlm()->respondWith('{"foods":[{"name":"Roti canai","kcal":310}]}');

    $this->artisan('llm:smoke', ['--text' => '1 roti canai', '--effort' => 'low'])
        ->expectsOutputToContain('Reasoning effort: low')
        ->assertExitCode(0);

    expect(config('llm.reasoning_effort'))->toBe('low');
});

it('refuses a thinking level it does not know', function () {
    config(['llm.driver' => 'openai']);

    $this->artisan('llm:smoke', ['--text' => '1 roti canai', '--effort' => 'none'])
        ->expectsOutputToContain('--effort must be low, medium, high, xhigh or default')
        ->assertExitCode(1);
});

it('runs a fix after the text estimate', function () {
    config(['llm.driver' => 'openai']);
    fakeLlm()
        ->respondWith('{"foods":[{"name":"Roti canai","quantity":2,"unit":"piece","kcal":620}]}')
        ->respondWith('{"foods":[{"name":"Roti canai","quantity":1,"unit":"piece","kcal":310}]}');

    $this->artisan('llm:smoke', ['--text' => '2 roti canai', '--fix' => 'only one'])
        ->expectsOutputToContain('Task: meal_text')
        ->expectsOutputToContain('Task: refine_meal')
        ->assertExitCode(0);

    expect(LlmRequest::query()->orderBy('id')->pluck('task')->all())->toBe(['meal_text', 'refine_meal']);
});

it('needs a text estimate to fix', function () {
    config(['llm.driver' => 'openai']);
    $fake = fakeLlm();

    $this->artisan('llm:smoke', ['--fix' => 'x'])
        ->expectsOutputToContain('needs --text')
        ->assertExitCode(1);

    expect($fake->calls())->toBe([]);
});

it('writes a smoke insight and chat answer for a user', function () {
    config(['llm.driver' => 'openai']);
    $fake = fakeLlm();
    $user = User::factory()->create(['locale' => 'ms']);

    $this->artisan('llm:smoke', ['--insight' => true, '--user' => $user->id])
        ->expectsOutputToContain('Task: weekly_insight')
        ->expectsOutputToContain('Protein was short on most days')
        ->assertExitCode(0);

    $this->artisan('llm:smoke', ['--chat' => 'How am I doing?', '--user' => $user->id])
        ->expectsOutputToContain('Task: chat')
        ->expectsOutputToContain('From your logs')
        ->assertExitCode(0);

    $prefix = "Data from my logs for the week (JSON):\n";
    $insight = $fake->calls()[0]['messages'];
    $week = json_decode(substr($insight[1]->text, strlen($prefix)), true)['week'];
    $chat = $fake->calls()[1]['messages'];

    expect($week['from'])->toBe($user->today()->startOfWeek(CarbonInterface::MONDAY)->subWeek()->toDateString())
        ->and($week['to'])->toBe($user->today()->startOfWeek(CarbonInterface::MONDAY)->subDay()->toDateString())
        ->and($insight[0]->text)->toContain('Malay (Bahasa Melayu)')
        ->and($chat[1]->text)->toStartWith('Data from my logs (JSON):')
        ->and(end($chat)->text)->toBe('How am I doing?')
        ->and(LlmRequest::query()->orderBy('id')->pluck('task')->all())->toBe(['weekly_insight', 'chat'])
        ->and(LlmRequest::query()->pluck('user_id')->unique()->all())->toBe([$user->id]);
});

it('needs a user for insight and chat', function () {
    config(['llm.driver' => 'openai']);
    $fake = fakeLlm();

    $this->artisan('llm:smoke', ['--insight' => true])
        ->expectsOutputToContain('need --user')
        ->assertExitCode(1);

    $this->artisan('llm:smoke', ['--chat' => 'Hi'])
        ->expectsOutputToContain('need --user')
        ->assertExitCode(1);

    $this->artisan('llm:smoke', ['--insight' => true, '--user' => 999999])
        ->expectsOutputToContain('need --user')
        ->assertExitCode(1);

    expect($fake->calls())->toBe([])
        ->and(LlmRequest::query()->count())->toBe(0);
});

it('says AI is turned off in the admin when .env has a driver but the admin switched it off', function () {
    config(['llm.driver' => 'openai']);
    $settings = new AiSettings;
    app()->instance(AiSettings::class, $settings);
    $settings->set('enabled', false, User::factory()->admin()->create());

    $this->artisan('llm:smoke', ['--text' => '2 roti canai'])
        ->expectsOutputToContain('AI is turned off on the admin AI settings page.')
        ->assertExitCode(1);
});
