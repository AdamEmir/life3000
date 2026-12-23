<?php

use App\Models\User;
use App\Modules\Nutrition\Enums\MealSource;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Nutrition\Models\MealItem;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 04:00:00'); // 12:00 in Kuala Lumpur
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function mealPayload(array $overrides = []): array
{
    return [
        'client_key' => fake()->uuid(),
        'eaten_on' => '2026-12-22',
        'meal_type' => 'lunch',
        'foods' => [['name' => 'Nasi lemak', 'quantity' => '1', 'unit' => 'plate', 'kcal' => '650']],
        ...$overrides,
    ];
}

it('logs a meal with its foods', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.meals.store'), mealPayload([
        'foods' => [
            ['name' => ' Nasi  lemak ', 'quantity' => '1', 'unit' => 'plate', 'kcal' => '650', 'protein_g' => '18', 'carbs_g' => '80', 'fat_g' => '28'],
            ['name' => 'Teh tarik', 'quantity' => '1', 'kcal' => '120'],
        ],
    ]))->assertRedirect(route('food.index'))->assertSessionHasNoErrors();

    $meal = $user->meals()->with('items')->sole();
    expect($meal->source)->toBe(MealSource::Manual)
        ->and($meal->meal_type)->toBe(MealType::Lunch)
        ->and($meal->eaten_on->toDateString())->toBe('2026-12-22')
        ->and($meal->items)->toHaveCount(2)
        ->and($meal->items[0]->name)->toBe('Nasi lemak')
        ->and($meal->items[0]->quantity)->toBe('1.00')
        ->and($meal->items[0]->unit)->toBe('plate')
        ->and($meal->items[0]->kcal)->toBe(650)
        ->and($meal->items[0]->protein_g)->toBe('18.0')
        ->and($meal->items[1]->unit)->toBeNull()
        ->and($meal->items[1]->protein_g)->toBe('0.0');
});

it('reads numbers as people type them', function (string $field, string $typed, string|int $stored) {
    $user = User::factory()->create();
    $food = ['name' => 'Nasi lemak', 'quantity' => '1', 'kcal' => '650', $field => $typed];

    $this->actingAs($user)->post(route('food.meals.store'), mealPayload(['foods' => [$food]]))
        ->assertSessionHasNoErrors();

    expect(MealItem::sole()->{$field})->toBe($stored);
})->with([
    ['kcal', '1,200', 1200],
    ['kcal', '1.200', 1200],
    ['quantity', '0,5', '0.50'],
    ['quantity', '1,250.5', '1250.50'],
    ['protein_g', '12,5', '12.5'],
]);

it('refuses numbers it cannot read', function (string $field, string $typed) {
    $user = User::factory()->create();
    $food = ['name' => 'Nasi lemak', 'quantity' => '1', 'kcal' => '650', $field => $typed];

    $this->actingAs($user)->post(route('food.meals.store'), mealPayload(['foods' => [$food]]))
        ->assertSessionHasErrors("foods.0.{$field}");

    expect(Meal::count())->toBe(0);
})->with([
    ['kcal', '12.5'],
    ['kcal', '6000'],
    ['protein_g', '-1'],
    ['quantity', '0'],
]);

it('saves a meal once when posted twice', function () {
    $user = User::factory()->create();
    $payload = mealPayload(['foods' => [
        ['name' => 'Nasi lemak', 'quantity' => '1', 'kcal' => '650'],
        ['name' => 'Teh tarik', 'quantity' => '1', 'kcal' => '120'],
    ]]);

    $this->actingAs($user)->post(route('food.meals.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('food.meals.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();

    expect(Meal::count())->toBe(1)
        ->and(MealItem::count())->toBe(2);
});

it('ignores an origin key on posted foods', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.meals.store'), mealPayload(['foods' => [
        ['name' => 'Nasi lemak', 'quantity' => '1', 'unit' => 'plate', 'kcal' => '650', 'origin' => 'yours'],
    ]]))->assertRedirect(route('food.index'))->assertSessionHasNoErrors();

    $item = $user->meals()->sole()->items()->sole();
    expect($item->name)->toBe('Nasi lemak')
        ->and($item->kcal)->toBe(650)
        ->and(Schema::hasColumn('meal_items', 'origin'))->toBeFalse()
        ->and($item->getAttributes())->not->toHaveKey('origin');
});

it('accepts a meal just after local midnight', function () {
    $user = User::factory()->create();
    $this->travelTo('2026-12-21 16:30:00'); // 00:30 on the 22nd in Kuala Lumpur

    $this->actingAs($user)->post(route('food.meals.store'), mealPayload(['eaten_on' => '2026-12-22']))
        ->assertSessionHasNoErrors();
    expect($user->meals()->sole()->eaten_on->toDateString())->toBe('2026-12-22');

    $this->actingAs($user)->post(route('food.meals.store'), mealPayload(['eaten_on' => '2026-12-23']))
        ->assertSessionHasErrors(['eaten_on' => "The date can't be in the future."]);
});

it('names the food row in errors', function (string $locale, string $attribute) {
    $user = User::factory()->create(['locale' => $locale]);

    $response = $this->actingAs($user)->post(route('food.meals.store'), mealPayload(['foods' => [
        ['name' => 'Nasi lemak', 'quantity' => '1', 'kcal' => '650'],
        ['name' => 'Teh tarik', 'quantity' => '1', 'kcal' => '120'],
        ['name' => 'Kuih', 'quantity' => '1', 'kcal' => ''],
    ]]));

    $response->assertSessionHasErrors('foods.2.kcal');
    $message = session('errors')->first('foods.2.kcal');
    expect($message)->toContain($attribute)
        ->not->toContain('services')
        ->not->toContain('servis');
})->with([
    ['en', 'calories'],
    ['ms', 'kalori'],
]);

it('refuses an empty meal, an unknown type and a missing key', function () {
    $user = User::factory()->create();
    $payload = mealPayload();
    unset($payload['client_key']);

    $this->actingAs($user)->post(route('food.meals.store'), mealPayload(['foods' => []]))->assertSessionHasErrors('foods');
    $this->actingAs($user)->post(route('food.meals.store'), mealPayload(['meal_type' => 'brunch']))->assertSessionHasErrors('meal_type');
    $this->actingAs($user)->post(route('food.meals.store'), $payload)->assertSessionHasErrors('client_key');

    expect(Meal::count())->toBe(0);
});

it('edits a meal and replaces its foods', function () {
    $user = User::factory()->create();
    $meal = logMeal($user, '2026-12-22', MealType::Lunch, [['Nasi lemak', 650], ['Teh tarik', 120]]);
    $key = $meal->client_key;

    $this->actingAs($user)->put(route('food.meals.update', $meal->id), [
        'eaten_on' => '2026-12-21',
        'meal_type' => 'dinner',
        'foods' => [['name' => 'Mee goreng', 'quantity' => '1', 'kcal' => '550']],
    ])->assertRedirect(route('food.index', ['date' => '2026-12-21']))->assertSessionHasNoErrors();

    $meal->refresh()->load('items');
    expect($meal->meal_type)->toBe(MealType::Dinner)
        ->and($meal->eaten_on->toDateString())->toBe('2026-12-21')
        ->and($meal->items)->toHaveCount(1)
        ->and($meal->items[0]->name)->toBe('Mee goreng')
        ->and($meal->client_key)->toBe($key)
        ->and($meal->source)->toBe(MealSource::Manual)
        ->and(MealItem::count())->toBe(1);
});

it('deletes a meal with its foods', function () {
    $user = User::factory()->create();
    $meal = logMeal($user, '2026-12-22', MealType::Lunch, [['Nasi lemak', 650], ['Teh tarik', 120]]);

    $this->actingAs($user)->from(route('food.index'))->delete(route('food.meals.destroy', $meal->id))
        ->assertRedirect(route('food.index'));

    expect(Meal::count())->toBe(0)
        ->and(MealItem::count())->toBe(0);
});

it('cannot reach another user meal', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $meal = logMeal($b, '2026-12-22', MealType::Lunch, [['Nasi lemak', 650]]);

    $this->actingAs($a)->put(route('food.meals.update', $meal->id), mealPayload(['meal_type' => 'dinner']))->assertNotFound();
    $this->actingAs($a)->delete(route('food.meals.destroy', $meal->id))->assertNotFound();

    $meal->refresh()->load('items');
    expect($meal->meal_type)->toBe(MealType::Lunch)
        ->and($meal->items)->toHaveCount(1);
});
