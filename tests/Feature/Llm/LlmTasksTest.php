<?php

use App\Modules\Llm\Clients\LlmClient;
use App\Modules\Llm\Clients\OpenAiCompatibleClient;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Models\LlmRequest;
use App\Modules\Llm\Tasks\EstimateMealFromPhoto;
use App\Modules\Llm\Tasks\EstimateMealFromText;
use App\Modules\Llm\Tasks\ParseServiceReceipt;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function useHttpLlm(?string $content): void
{
    app()->instance(LlmClient::class, new OpenAiCompatibleClient('https://llm.test/v1', 'u', 'p', 60000));
    Http::fake(['llm.test/*' => Http::response(okBody($content))]);
}

function failureOf(callable $call): ?LlmFailure
{
    try {
        $call();
    } catch (LlmException $e) {
        return $e->failure;
    }

    return null;
}

const MEAL_JSON = '{"foods":[{"name":"Roti canai","quantity":2,"unit":"piece","kcal":620,"protein_g":12,"carbs_g":80,"fat_g":26,"confidence":0.8},{"name":"Teh tarik","quantity":1,"unit":"cup","kcal":180,"protein_g":4,"carbs_g":30,"fat_g":5,"confidence":0.7}]}';

it('estimates a meal from text', function () {
    useHttpLlm(MEAL_JSON);

    $meal = app(EstimateMealFromText::class)->run(null, '2 roti canai and teh tarik');

    expect($meal->foods)->toHaveCount(2);
    Http::assertSent(fn (Request $r) => $r->data()['messages'][1]['content'] === '2 roti canai and teh tarik'
        && str_contains($r->data()['messages'][0]['content'], 'JSON'));
});

it('refuses an answer that is not JSON', function () {
    useHttpLlm('Sorry, I cannot help');

    expect(failureOf(fn () => app(EstimateMealFromText::class)->run(null, 'x')))->toBe(LlmFailure::InvalidJson);
});

it('clamps out-of-range values', function () {
    useHttpLlm('{"foods":[{"name":"X","kcal":99999,"protein_g":-3}]}');

    $food = app(EstimateMealFromText::class)->run(null, 'x')->foods[0];

    expect($food->kcal)->toBe(5000)->and($food->proteinG)->toBe(0.0);
});

it('fails when no food was found', function () {
    useHttpLlm('{"foods":[]}');

    expect(failureOf(fn () => app(EstimateMealFromText::class)->run(null, 'x')))->toBe(LlmFailure::NothingFound)
        ->and(LlmRequest::query()->sole()->status)->toBe('ok');
});

it('fails on a null answer', function () {
    useHttpLlm(null);

    expect(failureOf(fn () => app(EstimateMealFromText::class)->run(null, 'x')))->toBe(LlmFailure::EmptyContent)
        ->and(LlmRequest::query()->sole()->status)->toBe('empty_content');
});

it('sends the meal photo as an image', function () {
    Storage::fake('local');
    $path = UploadedFile::fake()->image('a.jpg')->store('users/1/meals', 'local');
    expect($path)->not->toBeFalse();
    useHttpLlm(MEAL_JSON);

    app(EstimateMealFromPhoto::class)->run(null, $path);

    $expected = base64_encode((string) Storage::disk('local')->get($path));
    Http::assertSent(function (Request $r) use ($expected) {
        $url = $r->data()['messages'][1]['content'][1]['image_url']['url'];

        return str_starts_with($url, 'data:image/jpeg;base64,') && substr($url, strlen('data:image/jpeg;base64,')) === $expected;
    });
});

it('reads a service receipt', function () {
    Storage::fake('local');
    Storage::disk('local')->put('users/1/receipts/a.jpg', 'x');
    useHttpLlm('{"serviced_on":"2026-12-20","items":[{"service":"engine_oil","cost":120},{"service":"oil_filter","cost":25}]}');

    $receipt = app(ParseServiceReceipt::class)->run(
        null, 'users/1/receipts/a.jpg', ['engine_oil' => 'Engine oil', 'oil_filter' => 'Oil filter'], CarbonImmutable::parse('2026-12-22'),
    );

    expect(array_map(fn ($i) => $i->serviceKey, $receipt->items))->toBe(['engine_oil', 'oil_filter']);
    Http::assertSent(fn (Request $r) => str_contains($r->data()['messages'][0]['content'], 'engine_oil')
        && str_contains($r->data()['messages'][0]['content'], '2026-12-22'));
});

it('fails on a receipt with nothing on it', function () {
    Storage::fake('local');
    Storage::disk('local')->put('users/1/receipts/a.jpg', 'x');
    useHttpLlm('{}');

    expect(failureOf(fn () => app(ParseServiceReceipt::class)->run(
        null, 'users/1/receipts/a.jpg', ['engine_oil' => 'Engine oil'], CarbonImmutable::parse('2026-12-22'),
    )))->toBe(LlmFailure::NothingFound);
});

it('asks every meal task for reasoning and the receipt for none', function () {
    foreach ([EstimateMealFromText::PROMPT, EstimateMealFromPhoto::PROMPT] as $prompt) {
        expect($prompt)->toContain('"reasoning"')->toContain('"portion"');
    }

    expect(ParseServiceReceipt::PROMPT)->not->toContain('reasoning')->not->toContain('portion');
});
