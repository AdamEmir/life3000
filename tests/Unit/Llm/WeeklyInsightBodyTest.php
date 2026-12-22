<?php

use App\Modules\Llm\Data\WeeklyInsightBody;

const WEEKLY_JSON = '{"headline":"Protein was short on most days, and your weight trend kept going down.","observations":[{"area":"food","text":"You logged food on 5 of 7 days and averaged 1,850 kcal, close to your 2,000 kcal target."},{"area":"food","text":"Protein averaged 82 g a day, under your 120 g target on 4 of the 5 logged days."},{"area":"weight","text":"Your 7-day average fell 0.4 kg this week, a steady pace."}],"suggestion":"Add a protein food to breakfast, like eggs or tofu, on at least 4 days next week."}';

it('reads an insight', function () {
    $body = WeeklyInsightBody::fromModelJson(json_decode(WEEKLY_JSON, true));

    expect($body)->not->toBeNull()
        ->and($body->headline)->toBe('Protein was short on most days, and your weight trend kept going down.')
        ->and(array_column($body->observations, 'area'))->toBe(['food', 'food', 'weight'])
        ->and($body->observations[2]['text'])->toBe('Your 7-day average fell 0.4 kg this week, a steady pace.')
        ->and($body->suggestion)->toBe('Add a protein food to breakfast, like eggs or tofu, on at least 4 days next week.')
        ->and(array_keys($body->toArray()))->toBe(['headline', 'observations', 'suggestion'])
        ->and($body->toArray()['observations'][0])->toBe(['area' => 'food', 'text' => 'You logged food on 5 of 7 days and averaged 1,850 kcal, close to your 2,000 kcal target.']);
});

it('reads an insight that is almost right', function () {
    $body = WeeklyInsightBody::fromModelJson([
        'headline' => '**A week**',
        'observations' => [
            ['area' => 'Nutrition', 'text' => 'one'],
            ['area' => 'WEIGHT', 'text' => 'two'],
            ['area' => 'car'],
            'not an entry',
            ['text' => str_repeat('long ', 80)],
            ['area' => 'food', 'text' => 'four'],
            ['area' => 'food', 'text' => 'five'],
            ['area' => 'food', 'text' => 'six'],
        ],
    ]);

    expect($body)->not->toBeNull()
        ->and($body->headline)->toBe('A week')
        ->and($body->observations)->toHaveCount(4)
        ->and(array_column($body->observations, 'area'))->toBe(['general', 'weight', 'general', 'food'])
        ->and($body->observations[1]['text'])->toBe('two')
        ->and(mb_strlen($body->observations[2]['text']))->toBeLessThanOrEqual(280)
        ->and($body->observations[3]['text'])->toBe('four')
        ->and($body->suggestion)->toBeNull();

    expect(WeeklyInsightBody::fromModelJson(['headline' => 'x', 'observations' => 'food was fine']))->toBeNull();
});

it('fails an insight without a headline or observations', function () {
    expect(WeeklyInsightBody::fromModelJson(['observations' => [['area' => 'food', 'text' => 'x']]]))->toBeNull()
        ->and(WeeklyInsightBody::fromModelJson(['headline' => 'x', 'observations' => []]))->toBeNull()
        ->and(WeeklyInsightBody::fromModelJson([]))->toBeNull();
});

it('never keeps a NUL from the model', function () {
    $body = WeeklyInsightBody::fromModelJson(json_decode('{"headline":"Good\\u0000 week","observations":[{"area":"food","text":"Fine\\u0007 days"}]}', true));

    expect($body?->headline)->toBe('Good week')
        ->and($body?->observations[0]['text'])->toBe('Fine days')
        ->and(json_encode($body?->toArray()))->not->toContain('\\u0000');
});
