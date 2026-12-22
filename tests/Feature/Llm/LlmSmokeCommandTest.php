<?php

use App\Modules\Llm\Models\LlmRequest;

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
