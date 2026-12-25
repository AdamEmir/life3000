<?php

use App\Models\User;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Models\MealItem;
use App\Modules\Nutrition\Models\SavedFood;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 04:00:00'); // 12:00 in Kuala Lumpur
});

it('saves a food for quick logging', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.saved.store'), [
        'name' => 'Teh tarik', 'serving_quantity' => '1', 'serving_unit' => 'cup', 'kcal' => '120',
        'protein_g' => '3', 'carbs_g' => '20,5', 'fat_g' => '',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $food = $user->savedFoods()->sole();
    expect($food->carbs_g)->toBe('20.5')->and($food->fat_g)->toBe('0.0');

    $this->actingAs($user)->get(route('food.index'))->assertInertia(fn (Assert $page) => $page
        ->where('savedFoods.0', [
            'id' => $food->id, 'name' => 'Teh tarik', 'servingQuantity' => 1, 'servingUnit' => 'cup',
            'kcal' => 120, 'proteinG' => 3, 'carbsG' => 20.5, 'fatG' => 0,
            'sugarG' => null, 'addedSugarG' => null, 'fibreG' => null, 'sodiumMg' => null,
        ]));
});

it('saves the extra nutrients', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.saved.store'), [
        'name' => 'Teh tarik', 'serving_quantity' => '1', 'kcal' => '120',
        'sugar_g' => '4,5', 'added_sugar_g' => '', 'fibre_g' => '1.5', 'sodium_mg' => '1,200',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $food = $user->savedFoods()->sole();
    expect($food->sugar_g)->toBe('4.5')->and($food->added_sugar_g)->toBeNull()
        ->and($food->fibre_g)->toBe('1.5')->and($food->sodium_mg)->toBe(1200);

    $this->actingAs($user)->get(route('food.index'))->assertInertia(fn (Assert $page) => $page
        ->where('savedFoods.0.sodiumMg', 1200)
        ->where('savedFoods.0.addedSugarG', null));
});

it('refuses out-of-range extras', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.saved.store'), [
        'name' => 'Teh tarik', 'serving_quantity' => '1', 'kcal' => '120', 'sodium_mg' => '50001', 'fibre_g' => '-1',
    ])->assertSessionHasErrors(['sodium_mg', 'fibre_g']);
});

it('lists saved foods by name', function () {
    $user = User::factory()->create();
    foreach (['teh tarik', 'Kopi O', 'Nasi lemak'] as $name) {
        SavedFood::factory()->for($user)->create(['name' => $name]);
    }

    $this->actingAs($user)->get(route('food.index'))->assertInertia(fn (Assert $page) => $page
        ->has('savedFoods', 3)
        ->where('savedFoods.0.name', 'Kopi O')
        ->where('savedFoods.1.name', 'Nasi lemak')
        ->where('savedFoods.2.name', 'teh tarik'));
});

it('refuses a duplicate name but keeps its own on edit', function () {
    $user = User::factory()->create();
    $food = SavedFood::factory()->for($user)->create(['name' => 'Teh tarik', 'kcal' => 120]);
    $payload = ['name' => 'Teh tarik', 'serving_quantity' => '1', 'kcal' => '130'];

    $this->actingAs($user)->post(route('food.saved.store'), $payload)
        ->assertSessionHasErrors(['name' => 'You already have a food with this name.']);

    $this->actingAs($user)->put(route('food.saved.update', $food), $payload)
        ->assertSessionHasNoErrors();

    expect($food->refresh()->kcal)->toBe(130)->and($user->savedFoods()->count())->toBe(1);
});

it('lets another user reuse a name', function () {
    SavedFood::factory()->create(['name' => 'Teh tarik']);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.saved.store'), ['name' => 'Teh tarik', 'serving_quantity' => '1', 'kcal' => '120'])
        ->assertSessionHasNoErrors();
});

it('deleting a saved food keeps logged meals', function () {
    $user = User::factory()->create();
    $food = SavedFood::factory()->for($user)->create(['name' => 'Teh tarik']);
    logMeal($user, '2026-12-22', MealType::Lunch, [['Teh tarik', 120]]);

    $this->actingAs($user)->delete(route('food.saved.destroy', $food))->assertRedirect();

    expect(SavedFood::count())->toBe(0)->and(MealItem::where('name', 'Teh tarik')->count())->toBe(1);
});

it('cannot reach another user saved food', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $food = SavedFood::factory()->for($b)->create(['name' => 'Kopi O']);
    $payload = ['name' => 'Changed', 'serving_quantity' => '1', 'kcal' => '10'];

    $this->actingAs($a)->put(route('food.saved.update', $food), $payload)->assertNotFound();
    $this->actingAs($a)->delete(route('food.saved.destroy', $food))->assertNotFound();
    $this->actingAs($a)->get(route('food.index'))->assertInertia(fn (Assert $page) => $page->has('savedFoods', 0));

    expect($food->refresh()->name)->toBe('Kopi O');
});

it('answers a name taken in the meantime with a name error, not a server error', function () {
    $user = User::factory()->create();
    $payload = ['name' => 'Teh tarik', 'serving_quantity' => '1', 'serving_unit' => 'cup', 'kcal' => '120'];

    // A second Save of the same name lands between validation and insert.
    $raced = false;
    SavedFood::creating(function () use ($user, $payload, &$raced) {
        if (! $raced) {
            $raced = true;
            $user->savedFoods()->create(['name' => $payload['name'], 'serving_quantity' => 1, 'kcal' => 1]);
        }
    });

    $this->actingAs($user)->post(route('food.saved.store'), $payload)
        ->assertRedirect()
        ->assertSessionHasErrors(['name' => 'You already have a food with this name.']);
});

it('answers a rename taken in the meantime with a name error', function () {
    $user = User::factory()->create();
    $food = $user->savedFoods()->create(['name' => 'Teh', 'serving_quantity' => 1, 'kcal' => 10]);

    $raced = false;
    SavedFood::updating(function () use ($user, &$raced) {
        if (! $raced) {
            $raced = true;
            $user->savedFoods()->create(['name' => 'Kopi', 'serving_quantity' => 1, 'kcal' => 1]);
        }
    });

    $this->actingAs($user)->put(route('food.saved.update', $food), [
        'name' => 'Kopi', 'serving_quantity' => '1', 'kcal' => '10',
    ])->assertRedirect()->assertSessionHasErrors(['name' => 'You already have a food with this name.']);
});
