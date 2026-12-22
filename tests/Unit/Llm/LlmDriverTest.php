<?php

use App\Modules\Llm\Enums\LlmDriver;

it('picks the driver from the environment', fn (string $explicit, string $base, string $env, ?LlmDriver $driver) => expect(LlmDriver::resolve($explicit, $base, $env))->toBe($driver))->with([
    ['', 'https://llm.test/v1', 'production', LlmDriver::OpenAi],
    ['', '', 'local', LlmDriver::Fake],
    ['', '', 'testing', LlmDriver::Fake],
    ['', '', 'production', null],
    ['fake', 'https://llm.test/v1', 'local', LlmDriver::Fake],
    ['fake', '', 'production', null],
    ['openai', '', 'local', null],
]);
