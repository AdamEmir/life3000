<?php

use App\Modules\Llm\Data\FoodReasoning;

it('reads the portion and one line per number', function () {
    $r = FoodReasoning::fromModelEntry([
        'portion' => "  1 plate,\n about 450 g ",
        'reasoning' => ['kcal' => 'Rice ~ 200 kcal', 'protein' => 'Egg and anchovies', 'carbs' => 'Mostly rice', 'fat' => 'Coconut milk'],
    ]);

    expect($r->portion)->toBe('1 plate, about 450 g')
        ->and($r->kcal)->toBe('Rice ~ 200 kcal')
        ->and($r->protein)->toBe('Egg and anchovies')
        ->and($r->carbs)->toBe('Mostly rice')
        ->and($r->fat)->toBe('Coconut milk')
        ->and($r->scale)->toBe(1.0);
});

it('reads the lines on sugar, fibre and sodium, and the grams the model assumed', function () {
    $r = FoodReasoning::fromModelEntry([
        'grams' => 450.6,
        'reasoning' => ['sugar' => 'Onions and coconut milk.', 'added_sugar' => 'Some curries add sugar.', 'fibre' => 'Rice and spices.', 'sodium' => 'Salty gravy.'],
    ]);

    expect([$r->sugar, $r->addedSugar, $r->fibre, $r->sodium])
        ->toBe(['Onions and coconut milk.', 'Some curries add sugar.', 'Rice and spices.', 'Salty gravy.'])
        ->and($r->grams)->toBe(451)
        ->and($r->portion)->toBeNull();

    expect(FoodReasoning::fromModelEntry(['grams' => 'lots', 'portion' => '1 plate'])->grams)->toBeNull()
        ->and(FoodReasoning::fromModelEntry(['grams' => 0, 'portion' => '1 plate'])->grams)->toBeNull()
        ->and(FoodReasoning::fromModelEntry(['grams' => 99999, 'portion' => '1 plate'])->grams)->toBe(10000)
        ->and(FoodReasoning::fromModelEntry(['grams' => 300])->grams)->toBe(300);
});

it('keeps the new notes through a save and back', function () {
    $saved = ['portion' => '1 plate', 'grams' => 450, 'kcal' => 'a', 'protein' => null, 'carbs' => null, 'fat' => null,
        'sugar' => 's', 'addedSugar' => null, 'fibre' => 'f', 'sodium' => 'n', 'scale' => 1.5];

    expect(FoodReasoning::fromArray($saved)->toArray())->toBe($saved);
});

it('cuts long lines instead of refusing them', function () {
    $r = FoodReasoning::fromModelEntry([
        'portion' => str_repeat('b', 150),
        'reasoning' => ['kcal' => str_repeat('a', 250), 'protein' => str_repeat('é', 250)],
    ]);

    expect(mb_strlen($r->kcal))->toBe(200)
        ->and(mb_strlen($r->portion))->toBe(120)
        ->and(mb_strlen($r->protein))->toBe(200);
});

it('reads reasoning and never fails on a bad one', function () {
    expect(FoodReasoning::fromModelEntry(['reasoning' => 'because']))->toBeNull();

    $r = FoodReasoning::fromModelEntry(['portion' => '1 plate', 'reasoning' => ['kcal' => 620, 'protein' => ['x'], 'carbs' => '', 'fat' => null]]);
    expect($r->portion)->toBe('1 plate')
        ->and([$r->kcal, $r->protein, $r->carbs, $r->fat])->toBe([null, null, null, null]);

    expect(FoodReasoning::fromModelEntry(['portion' => '   ', 'reasoning' => ['kcal' => "\n"]]))->toBeNull()
        ->and(FoodReasoning::fromModelEntry(['reasoning' => ['kcal' => "Rice\x00\x07 bowl"]])->kcal)->toBe('Rice bowl');
});

it('reads stored or submitted notes', function () {
    $r = FoodReasoning::fromArray(['portion' => '1 plate', 'kcal' => ' x ', 'scale' => 1.5, 'extra' => 'y']);

    expect($r->portion)->toBe('1 plate')
        ->and($r->kcal)->toBe('x')
        ->and($r->scale)->toBe(1.5)
        ->and($r->toArray())->not->toHaveKey('extra')
        ->and(FoodReasoning::fromArray(['portion' => 'p', 'scale' => 'abc'])->scale)->toBe(1.0)
        ->and(FoodReasoning::fromArray(['portion' => 'p', 'scale' => 1000])->scale)->toBe(100.0)
        ->and(FoodReasoning::fromArray(['portion' => 'p', 'scale' => 0])->scale)->toBe(0.01)
        ->and(FoodReasoning::fromArray('text'))->toBeNull()
        ->and(FoodReasoning::fromArray(['scale' => 2]))->toBeNull();
});
