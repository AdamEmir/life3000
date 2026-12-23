<?php

use App\Modules\Llm\Data\LlmOptions;
use App\Modules\Llm\Enums\LlmTask;

it('takes the thinking level from the config, and leaves it to the model when unset or unknown', function (?string $set, ?string $sent) {
    config(['llm.reasoning_effort' => $set]);

    expect(LlmOptions::forTask(LlmTask::MealText)->reasoningEffort)->toBe($sent);
})->with([
    'low' => ['low', 'low'],
    'medium' => ['medium', 'medium'],
    'high' => ['high', 'high'],
    'xhigh' => ['xhigh', 'xhigh'],
    'written in capitals' => [' HIGH ', 'high'],
    'unset' => [null, null],
    'empty' => ['', null],
    // Thinking stays on: "none" would switch it off, so it is not accepted.
    'none' => ['none', null],
    'unknown' => ['fast', null],
]);
