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
