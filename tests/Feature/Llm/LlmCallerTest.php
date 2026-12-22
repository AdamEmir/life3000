<?php

use App\Models\User;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Models\LlmRequest;
use App\Modules\Llm\Services\LlmCaller;

function callJson(?User $user = null): array
{
    return app(LlmCaller::class)->json($user, LlmTask::MealText, [LlmMessage::user('2 roti canai')]);
}

it('logs a successful call with its tokens and time', function () {
    $user = User::factory()->create();
    fakeLlm()->respondWith('{"foods":[]}');

    expect(callJson($user))->toBe(['foods' => []]);

    $row = LlmRequest::query()->sole();
    expect($row->user_id)->toBe($user->id)
        ->and($row->task)->toBe('meal_text')
        ->and($row->model)->toBe('fake')
        ->and($row->tokens_in)->toBe(100)
        ->and($row->tokens_out)->toBe(200)
        ->and($row->status)->toBe('ok')
        ->and($row->ms)->toBeGreaterThanOrEqual(0);
});

it('reads JSON wrapped in a code fence or prose', function (string $answer) {
    fakeLlm()->respondWith($answer);

    expect(callJson())->toBe(['a' => 1]);
})->with([
    "```json\n{\"a\":1}\n```",
    "```\n{\"a\":1}\n```",
    'Here you go: {"a":1} Enjoy',
    "{\"a\":1}\nNote: estimates only.",
    "```json\n{\"a\":1}\n```\nHope this helps!",
    "Sure!\n{\"a\":1}",
]);

it('logs only the first 100 characters of a long model id', function () {
    fakeLlm()->respondWith('{"foods":[]}', model: str_repeat('m', 150));

    callJson();

    expect(LlmRequest::query()->sole()->model)->toHaveLength(100);
});

it('logs and refuses an answer that is not JSON', function (string $answer) {
    fakeLlm()->respondWith($answer);

    try {
        callJson();
        $this->fail('Expected an LlmException');
    } catch (LlmException $e) {
        expect($e->failure)->toBe(LlmFailure::InvalidJson);
    }

    expect(LlmRequest::query()->sole()->status)->toBe('invalid_json');
})->with(['not json at all', '[1,2]']);

it('logs a failed call', function () {
    fakeLlm()->failWith(LlmFailure::Timeout);

    try {
        callJson();
        $this->fail('Expected an LlmException');
    } catch (LlmException $e) {
        expect($e->failure)->toBe(LlmFailure::Timeout);
    }

    $row = LlmRequest::query()->sole();
    expect($row->status)->toBe('timeout')
        ->and($row->tokens_in)->toBeNull()
        ->and($row->model)->toBe('Muse-Glimmer-1.5');
});

it('logs a call without a user', function () {
    fakeLlm()->respondWith('{}');

    callJson(null);

    expect(LlmRequest::query()->sole()->user_id)->toBeNull();
});
