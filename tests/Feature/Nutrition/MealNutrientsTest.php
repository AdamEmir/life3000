<?php

use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 04:00:00');
});

/**
 * One food with the given extra fields, as the meal form posts it.
 *
 * @param  array<string, mixed>  $food
 * @return array<string, mixed>
 */
function nutrientsPayload(array $food): array
{
    return [
        'client_key' => fake()->uuid(),
        'eaten_on' => '2026-12-22',
        'meal_type' => 'dinner',
        'foods' => [['name' => 'Nasi kandar', 'quantity' => '1', 'unit' => 'plate', 'kcal' => '420', ...$food]],
    ];
}

it('saves sugar, added sugar, fibre and sodium and shows them', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.meals.store'), nutrientsPayload([
        'sugar_g' => '4,5', 'added_sugar_g' => '0', 'fibre_g' => '2', 'sodium_mg' => '1,250',
    ]))->assertSessionHasNoErrors();

    $item = $user->meals()->sole()->items()->sole();
    expect([$item->sugar_g, $item->added_sugar_g, $item->fibre_g, $item->sodium_mg])->toBe(['4.5', '0.0', '2.0', 1250]);

    $this->get(route('food.index'))->assertInertia(fn ($page) => $page
        ->where('meals.0.items.0.sugarG', 4.5)
        ->where('meals.0.items.0.addedSugarG', 0)
        ->where('meals.0.items.0.fibreG', 2)
        ->where('meals.0.items.0.sodiumMg', 1250));
});

it('keeps a blank nutrient as unknown, not zero', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.meals.store'), nutrientsPayload(['sugar_g' => '', 'sodium_mg' => null]))
        ->assertSessionHasNoErrors();

    $item = $user->meals()->sole()->items()->sole();
    expect([$item->sugar_g, $item->added_sugar_g, $item->fibre_g, $item->sodium_mg])->toBe([null, null, null, null]);

    $this->get(route('food.index'))->assertInertia(fn ($page) => $page
        ->where('meals.0.items.0.sugarG', null)
        ->where('meals.0.items.0.sodiumMg', null));
});

it('refuses nutrients out of range', function (string $field, string $value) {
    $this->actingAs(User::factory()->create())
        ->post(route('food.meals.store'), nutrientsPayload([$field => $value]))
        ->assertSessionHasErrors("foods.0.{$field}");
})->with([
    'sugar over 1000 g' => ['sugar_g', '1001'],
    'negative fibre' => ['fibre_g', '-1'],
    'added sugar not a number' => ['added_sugar_g', 'lots'],
    'sodium over 50000 mg' => ['sodium_mg', '50001'],
    'sodium with decimals' => ['sodium_mg', '1.5'],
]);

it('names the nutrient fields in meal error messages', function (string $field, string $value, string $name) {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.meals.store'), nutrientsPayload([$field => $value]))
        ->assertSessionHasErrors("foods.0.$field");

    expect(session('errors')->first("foods.0.$field"))->toContain($name)->not->toContain("foods.0.$field");
})->with([
    ['sugar_g', '2000', 'total sugar'],
    ['added_sugar_g', '2000', 'added sugar'],
    ['fibre_g', '2000', 'fibre'],
    ['sodium_mg', '60000', 'sodium'],
]);
