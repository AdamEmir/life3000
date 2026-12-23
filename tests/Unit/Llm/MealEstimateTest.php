<?php

use App\Modules\Llm\Data\MealEstimate;

function mealFoods(array $json): array
{
    return MealEstimate::fromModelJson($json)->toArray()['foods'];
}

it('reads and clamps the foods', function () {
    $foods = mealFoods(json_decode('{"foods":[
      {"name":"  Roti   canai ","quantity":2,"unit":"piece","kcal":620,"protein_g":12,"carbs_g":80,"fat_g":26,"confidence":0.8},
      {"name":"Teh tarik","quantity":"1","unit":"cup","kcal":"180","protein_g":"4,5","carbs_g":30,"fat_g":5,"confidence":1.4},
      {"name":"","kcal":100},
      {"name":"Mystery","kcal":-50,"protein_g":5000,"quantity":0,"unit":"a very long unit name over twenty"}]}', true));

    expect($foods)->toHaveCount(3)
        ->and($foods[0])->toBe(['name' => 'Roti canai', 'quantity' => 2.0, 'unit' => 'piece', 'kcal' => 620, 'proteinG' => 12.0, 'carbsG' => 80.0, 'fatG' => 26.0, 'sugarG' => null, 'addedSugarG' => null, 'fibreG' => null, 'sodiumMg' => null, 'confidence' => 0.8, 'reasoning' => null])
        ->and($foods[1])->toBe(['name' => 'Teh tarik', 'quantity' => 1.0, 'unit' => 'cup', 'kcal' => 180, 'proteinG' => 4.5, 'carbsG' => 30.0, 'fatG' => 5.0, 'sugarG' => null, 'addedSugarG' => null, 'fibreG' => null, 'sodiumMg' => null, 'confidence' => 1.0, 'reasoning' => null])
        ->and($foods[2])->toBe(['name' => 'Mystery', 'quantity' => 1.0, 'unit' => 'a very long unit nam', 'kcal' => 0, 'proteinG' => 1000.0, 'carbsG' => 0.0, 'fatG' => 0.0, 'sugarG' => null, 'addedSugarG' => null, 'fibreG' => null, 'sodiumMg' => null, 'confidence' => null, 'reasoning' => null]);
});

it('reads numbers written as text', function () {
    $kcal = fn (mixed $v): int => mealFoods(['foods' => [['name' => 'x', 'kcal' => $v]]])[0]['kcal'];

    expect($kcal('620 kcal'))->toBe(620)
        ->and($kcal('1,200'))->toBe(1200)
        ->and($kcal(620.6))->toBe(621)
        ->and($kcal('lots'))->toBe(0)
        ->and(mealFoods(['foods' => [['name' => 'x', 'protein_g' => '4,5']]])[0]['proteinG'])->toBe(4.5);
});

it('keeps at most 30 foods', function () {
    $entries = array_map(fn (int $i): array => ['name' => "Food {$i}", 'kcal' => 10], range(1, 35));

    expect(mealFoods(['foods' => $entries]))->toHaveCount(30);
});

it('has no foods for an answer without a food list', function () {
    expect(mealFoods(['answer' => 'x']))->toBe([])
        ->and(mealFoods(['foods' => 'x']))->toBe([]);
});

it('never crashes on numbers that are not finite', function () {
    $food = mealFoods(['foods' => [['name' => 'x', 'kcal' => '1e999', 'quantity' => 1e30, 'protein_g' => '1e999']]])[0];

    expect($food['kcal'])->toBe(0)->and($food['quantity'])->toBe(10000.0)->and($food['proteinG'])->toBe(0.0);
});

it('keeps the numbers when the reasoning is broken', function () {
    $foods = mealFoods(json_decode('{"foods":[{"name":"Roti canai","kcal":620,"reasoning":"x","portion":["y"]}]}', true));

    expect($foods)->toHaveCount(1)
        ->and($foods[0]['kcal'])->toBe(620)
        ->and($foods[0]['reasoning'])->toBeNull();
});

it('passes reasoning through to the array', function () {
    $foods = mealFoods(['foods' => [['name' => 'x', 'portion' => '2 pieces', 'reasoning' => ['kcal' => 'a']]]]);

    expect($foods[0]['reasoning'])->toBe([
        'portion' => '2 pieces', 'grams' => null, 'kcal' => 'a', 'protein' => null, 'carbs' => null, 'fat' => null,
        'sugar' => null, 'addedSugar' => null, 'fibre' => null, 'sodium' => null, 'scale' => 1.0,
    ]);
});

it('reads sugar, added sugar, fibre and sodium, and leaves the unknown ones null', function () {
    $food = mealFoods(['foods' => [[
        'name' => 'Nasi kandar', 'kcal' => 420,
        'sugar_g' => '4,5', 'added_sugar_g' => null, 'fibre_g' => 2, 'sodium_mg' => 650.4,
    ]]])[0];

    expect([$food['sugarG'], $food['addedSugarG'], $food['fibreG'], $food['sodiumMg']])->toBe([4.5, null, 2.0, 650]);

    $clamped = mealFoods(['foods' => [[
        'name' => 'x', 'sugar_g' => 5000, 'added_sugar_g' => -3, 'fibre_g' => 'lots', 'sodium_mg' => 99999,
    ]]])[0];

    expect([$clamped['sugarG'], $clamped['addedSugarG'], $clamped['fibreG'], $clamped['sodiumMg']])->toBe([1000.0, 0.0, null, 50000]);
});
