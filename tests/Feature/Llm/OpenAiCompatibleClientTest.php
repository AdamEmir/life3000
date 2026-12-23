<?php

use App\Modules\Llm\Clients\OpenAiCompatibleClient;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Data\LlmOptions;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function okBody(?string $content): array
{
    return [
        'model' => 'Muse-Glimmer-1.5',
        'choices' => [['message' => ['content' => $content, 'reasoning' => '...']]],
        'usage' => ['prompt_tokens' => 812, 'completion_tokens' => 1430],
    ];
}

function llmOptions(): LlmOptions
{
    return new LlmOptions(LlmTask::MealPhoto, 'Muse-Glimmer-1.5', 6000, 0.2);
}

function llmClient(?string $username = 'user'): OpenAiCompatibleClient
{
    return new OpenAiCompatibleClient('https://llm.test/v1/', $username, 'secret', 60000);
}

function llmFailure(callable $call): ?LlmException
{
    try {
        $call();
    } catch (LlmException $e) {
        return $e;
    }

    return null;
}

it('posts an OpenAI chat request with basic auth and JSON mode', function () {
    Http::fake(['llm.test/*' => Http::response(okBody('{"foods":[]}'))]);

    $response = llmClient()->chat(
        [LlmMessage::system('S'), LlmMessage::user('2 roti canai', 'data:image/jpeg;base64,AAAA')],
        llmOptions(),
    );

    Http::assertSent(fn (Request $request) => $request->url() === 'https://llm.test/v1/chat/completions'
        && $request->header('Authorization') === ['Basic '.base64_encode('user:secret')]
        && $request['model'] === 'Muse-Glimmer-1.5'
        && $request['max_tokens'] === 6000
        && $request['response_format'] === ['type' => 'json_object']
        && $request['messages'][1]['content'][1] === ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,AAAA']]);

    expect($response->content)->toBe('{"foods":[]}')
        ->and($response->model)->toBe('Muse-Glimmer-1.5')
        ->and($response->tokensIn)->toBe(812)
        ->and($response->tokensOut)->toBe(1430);
});

it('asks for a thinking level only when one is set', function () {
    Http::fake(['llm.test/*' => Http::response(okBody('{"foods":[]}'))]);

    llmClient()->chat([LlmMessage::user('x')], new LlmOptions(LlmTask::MealText, 'Muse-Glimmer-1.5', 6000, 0.2, 'low'));
    llmClient()->chat([LlmMessage::user('x')], llmOptions());

    $sent = Http::recorded()->map(fn (array $pair) => $pair[0]->data());
    expect($sent[0]['reasoning_effort'])->toBe('low')
        ->and($sent[1])->not->toHaveKey('reasoning_effort');
});

it('sends no auth header without a username', function () {
    Http::fake(['llm.test/*' => Http::response(okBody('{}'))]);

    llmClient(null)->chat([LlmMessage::user('hi')], llmOptions());

    Http::assertSent(fn (Request $request) => ! $request->hasHeader('Authorization'));
});

it('treats a missing or empty answer as a failure', function (?string $content) {
    Http::fake(['llm.test/*' => Http::response(okBody($content))]);

    $e = llmFailure(fn () => llmClient()->chat([LlmMessage::user('hi')], llmOptions()));

    expect($e?->failure)->toBe(LlmFailure::EmptyContent);
})->with([null, '', '   ']);

it('names a refused login', function (int $status) {
    Http::fake(['llm.test/*' => Http::response('no', $status)]);

    expect(llmFailure(fn () => llmClient()->chat([LlmMessage::user('hi')], llmOptions()))?->failure)
        ->toBe(LlmFailure::Unauthorized);
})->with([401, 403]);

it('names a server that cannot answer', function (int $status) {
    Http::fake(['llm.test/*' => Http::response('no', $status)]);

    expect(llmFailure(fn () => llmClient()->chat([LlmMessage::user('hi')], llmOptions()))?->failure)
        ->toBe(LlmFailure::Unavailable);
})->with([404, 429, 500, 503]);

it('names a timeout', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));
    expect(llmFailure(fn () => llmClient()->chat([LlmMessage::user('hi')], llmOptions()))?->failure)
        ->toBe(LlmFailure::Timeout);
});

it('names an unreachable server', function () {
    Http::fake(fn () => throw new ConnectionException('Could not resolve host'));
    expect(llmFailure(fn () => llmClient()->chat([LlmMessage::user('hi')], llmOptions()))?->failure)
        ->toBe(LlmFailure::Unavailable);
});

it('never puts credentials, the prompt or the image in an error', function () {
    Http::fake(['llm.test/*' => Http::response('boom', 500)]);

    $e = llmFailure(fn () => llmClient()->chat(
        [LlmMessage::user('2 roti canai', 'data:image/jpeg;base64,AAAA')],
        llmOptions(),
    ));

    expect($e)->not->toBeNull();
    foreach (['secret', 'user:', 'AAAA', '2 roti canai', 'llm.test', 'boom'] as $needle) {
        expect($e->getMessage())->not->toContain($needle);
    }
});

it('maps any unexpected throwable to Unavailable without chaining it', function () {
    Http::fake(fn () => throw new RuntimeException('cURL error 6: Could not resolve host https://user:secret@llm.test/v1'));

    $e = llmFailure(fn () => llmClient()->chat([LlmMessage::user('hi')], llmOptions()));

    expect($e?->failure)->toBe(LlmFailure::Unavailable)
        ->and($e->getPrevious())->toBeNull();
    foreach (['secret', 'user:', 'llm.test'] as $needle) {
        expect($e->getMessage())->not->toContain($needle);
    }
});
