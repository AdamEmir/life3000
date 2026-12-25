<?php

use App\Models\User;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Profile\Models\Profile;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 04:00:00'); // 12:00 in Kuala Lumpur
});

it('shows a day of meals with totals against the targets', function () {
    $user = User::factory()->create();
    Profile::factory()->for($user)->create(['target_kcal' => 2100, 'target_protein_g' => 140, 'target_carbs_g' => 230, 'target_fat_g' => 58]);
    logMeal($user, '2026-12-22', MealType::Lunch, [['Nasi lemak', 650, 18, 80, 28], ['Teh tarik', 120, 3, 20, 3.5]]);
    logMeal($user, '2026-12-22', MealType::Breakfast, [['Roti canai', 360, 7.5, 45, 16.5]]);
    logMeal($user, '2026-12-21', MealType::Dinner, [['Nasi goreng', 800]]);

    $this->actingAs($user)->get(route('food.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('nutrition/Index')
            ->has('meals', 2)
            ->where('meals.0.mealType', 'breakfast')
            ->where('meals.1.mealType', 'lunch')
            ->where('meals.1.totals.kcal', 770)
            ->has('meals.1.items', 2)
            ->where('meals.1.items.0.name', 'Nasi lemak')
            ->where('day.eaten.kcal', 1130)
            ->where('day.eaten.proteinG', 28.5)
            ->where('day.remaining.kcal', 970)
            ->where('day.kcalPercent', 54)
            ->where('date', '2026-12-22')
            ->where('today', '2026-12-22')
            ->where('previousDate', '2026-12-21')
            ->where('nextDate', null));
});

it('opens another day and falls back to today for a bad date', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-21', MealType::Dinner, [['Nasi goreng', 800]]);

    $this->actingAs($user)->get(route('food.index', ['date' => '2026-12-21']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('date', '2026-12-21')
            ->has('meals', 1)
            ->where('meals.0.mealType', 'dinner')
            ->where('previousDate', '2026-12-20')
            ->where('nextDate', '2026-12-22'));

    foreach (['2026-12-23', 'nonsense', '2026-02-30', '1999-12-31'] as $bad) {
        $this->actingAs($user)->get(route('food.index', ['date' => $bad]))
            ->assertInertia(fn (Assert $page) => $page->where('date', '2026-12-22')->has('meals', 0));
    }
});

it("uses the user's own today after midnight", function () {
    $user = User::factory()->create();

    $this->travelTo('2026-12-21 16:30:00'); // 00:30 on the 22nd in Kuala Lumpur
    $this->actingAs($user)->get(route('food.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('date', '2026-12-22')
            ->where('today', '2026-12-22')
            ->where('suggestedMealType', 'snack'));

    $this->travelTo('2026-12-22 04:00:00');
    $this->actingAs($user)->get(route('food.index'))
        ->assertInertia(fn (Assert $page) => $page->where('suggestedMealType', 'lunch'));
});

it('has no remaining without a body profile', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-22', MealType::Lunch, [['Nasi lemak', 500]]);

    $this->actingAs($user)->get(route('food.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('day.targets', null)
            ->where('day.remaining', null)
            ->where('day.kcalPercent', null)
            ->where('day.eaten.kcal', 500));
});

it("never shows another user's meals", function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    logMeal($b, '2026-12-22', MealType::Lunch, [['Nasi lemak', 650]]);

    $this->actingAs($a)->get(route('food.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meals', [])
            ->where('day.eaten.kcal', 0));
});

it('sends the extra nutrients and limits', function () {
    $this->travelTo('2026-12-25 12:00:00');
    $user = User::factory()->create();
    Profile::factory()->for($user)->create(['target_kcal' => 2520, 'target_protein_g' => 140, 'target_carbs_g' => 230, 'target_fat_g' => 58]);
    logMeal($user, '2026-12-25', MealType::Lunch, [
        ['Nasi lemak', 650, 18, 80, 28, ['sodium_mg' => 900, 'added_sugar_g' => 4.0]],
        ['Teh tarik', 120, 3, 20, 3.5, ['added_sugar_g' => 18.5]],
        ['Pisang', 90],
    ]);

    $this->actingAs($user)->get(route('food.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('day.eaten.sodiumMg', 900)
            ->where('day.eaten.addedSugarG', 22.5)
            ->where('day.eaten.fibreG', null)
            ->where('day.eaten.foodCount', 3)
            ->where('day.eaten.extrasKnown', 2)
            ->where('nutrientLimits.addedSugarMaxG', 63));
});

it('marks the logged days of the shown week', function () {
    $user = User::factory()->create();
    logMeal($user, '2026-12-15', MealType::Lunch, [['Nasi', 500]]);
    logMeal($user, '2026-12-23', MealType::Lunch, [['Nasi', 500]]);

    $this->actingAs($user)->get(route('food.index', ['date' => '2026-12-16']))
        ->assertInertia(fn (Assert $page) => $page->where('loggedDates', ['2026-12-15']));
});
