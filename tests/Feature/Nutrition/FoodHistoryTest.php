<?php

use App\Models\User;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Services\FoodHistory;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 04:00:00'); // 12:00 in Kuala Lumpur
});

/** Open the Food page and run the deferred "history" reload against its props. */
function withHistory(User $user, Closure $assert): void
{
    test()->actingAs($user)->get(route('food.index'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps('history', $assert));
}

it('keeps both lists off the first response and loads them deferred', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-21', MealType::Lunch, [['Nasi lemak', 650]]);

    $this->actingAs($user)->get(route('food.index'))
        ->assertInertia(fn (Assert $page) => $page->missing('usualMeals')->missing('foodHistory'));

    withHistory($user, fn (Assert $reload) => $reload
        ->has('usualMeals.lunch', 1)
        ->has('foodHistory', 1));
});

it('groups usual meals by the same foods, most often first', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-10', MealType::Lunch, [['Nasi lemak', 600], ['Teh tarik', 100]]);
    logMeal($user, '2026-12-12', MealType::Lunch, [['Roti canai', 360]]);
    logMeal($user, '2026-12-15', MealType::Lunch, [['Teh tarik', 110], ['Nasi lemak', 640]]);
    logMeal($user, '2026-12-20', MealType::Lunch, [['Nasi lemak', 650], ['Teh tarik', 120]]);

    withHistory($user, fn (Assert $reload) => $reload
        ->where('usualMeals.lunch.0.times', 3)
        ->where('usualMeals.lunch.0.kcal', 770)
        ->where('usualMeals.lunch.0.foods.0.name', 'Nasi lemak')
        ->where('usualMeals.lunch.1.times', 1)
        ->where('usualMeals.lunch.1.foods.0.name', 'Roti canai'));
});

it('breaks a tie by the most recent meal', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-20', MealType::Dinner, [['Mee goreng', 500]]);
    logMeal($user, '2026-12-21', MealType::Dinner, [['Satay', 400]]);

    withHistory($user, fn (Assert $reload) => $reload
        ->where('usualMeals.dinner.0.foods.0.name', 'Satay')
        ->where('usualMeals.dinner.1.foods.0.name', 'Mee goreng'));
});

it('keeps at most 4 usual meals per type and lists every type', function () {
    $user = User::factory()->create();
    foreach (range(1, 5) as $i) {
        logMeal($user, '2026-12-1'.$i, MealType::Lunch, [["Lunch {$i}", 500]]);
    }

    withHistory($user, fn (Assert $reload) => $reload
        ->has('usualMeals.lunch', 4)
        ->where('usualMeals.dinner', [])
        ->where('usualMeals.breakfast', [])
        ->where('usualMeals.snack', []));
});

it("counts 30 days back from the user's own today", function () {
    // The 21st in UTC is already the 22nd in Kuala Lumpur: day 30 back is the 23rd of November there, the 22nd in UTC.
    $this->travelTo('2026-12-21 17:00:00');
    $user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    logMeal($user, '2026-11-23', MealType::Lunch, [['In', 500]]);
    logMeal($user, '2026-11-22', MealType::Lunch, [['Out', 500]]);

    withHistory($user, fn (Assert $reload) => $reload
        ->has('usualMeals.lunch', 1)
        ->where('usualMeals.lunch.0.foods.0.name', 'In')
        ->has('foodHistory', 2));
});

it('merges foods that differ only by case and spaces', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-20', MealType::Snack, [['Teh Tarik', 120]]);
    logMeal($user, '2026-12-21', MealType::Snack, [['teh tarik ', 120]]);

    withHistory($user, fn (Assert $reload) => $reload
        ->has('foodHistory', 1)
        ->where('foodHistory.0.uses', 2)
        ->has('usualMeals.snack', 1)
        ->where('usualMeals.snack.0.times', 2));
});

it('takes history numbers from the most recent use', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-21', MealType::Lunch, [['Nasi lemak', 700]]);
    logMeal($user, '2026-12-10', MealType::Lunch, [['Nasi lemak', 500]]);

    withHistory($user, fn (Assert $reload) => $reload
        ->has('foodHistory', 1)
        ->where('foodHistory.0.food.kcal', 700)
        ->where('foodHistory.0.uses', 2));
});

it('caps history at the 200 most recently used foods', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-01', MealType::Lunch, [['Oldest', 100]]);
    logMeal($user, '2026-12-02', MealType::Lunch, array_map(fn (int $i) => ["Food {$i}", 100], range(1, 200)));

    withHistory($user, fn (Assert $reload) => $reload
        ->has('foodHistory', 200)
        ->where('foodHistory.0.food.name', 'Food 200')
        ->where('foodHistory', fn ($foods) => ! collect($foods)->pluck('food.name')->contains('Oldest')));
});

it("never shows another user's meals", function () {
    $user = User::factory()->create();
    logMeal(User::factory()->create(), '2026-12-21', MealType::Lunch, [['Secret', 500]]);

    withHistory($user, fn (Assert $reload) => $reload
        ->where('usualMeals.lunch', [])
        ->where('foodHistory', []));
});

it('carries the extra nutrients', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-21', MealType::Breakfast, [['Teh tarik', 120, 3, 20, 4, ['sugar_g' => 12, 'sodium_mg' => 640]]]);

    $food = app(FoodHistory::class)->foods($user)[0]->food;
    expect($food->sugarG)->toBe(12.0)->and($food->sodiumMg)->toBe(640)
        ->and($food->fibreG)->toBeNull()->and($food->addedSugarG)->toBeNull();

    withHistory($user, fn (Assert $reload) => $reload
        ->where('usualMeals.breakfast.0.foods.0.sugarG', 12)
        ->where('usualMeals.breakfast.0.foods.0.sodiumMg', 640)
        ->where('usualMeals.breakfast.0.foods.0.fibreG', null));
});
