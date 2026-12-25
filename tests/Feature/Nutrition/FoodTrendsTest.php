<?php

use App\Models\User;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Profile\Models\Profile;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-25 12:00:00');
});

/** A user with targets 2,000 kcal / 120 g protein and the brief's meals. */
function trendUser(): User
{
    $user = User::factory()->create(['timezone' => 'UTC']);
    Profile::factory()->for($user)->create(['target_kcal' => 2000, 'target_protein_g' => 120, 'target_carbs_g' => 230, 'target_fat_g' => 58]);
    logMeal($user, '2026-12-18', MealType::Lunch, [['Old', 3000]]);
    logMeal($user, '2026-12-19', MealType::Lunch, [['Rice', 2000, 100, 0, 0, ['sodium_mg' => 2500, 'fibre_g' => 20, 'added_sugar_g' => 30]]]);
    logMeal($user, '2026-12-21', MealType::Lunch, [['Soup', 1500, 80, 0, 0, ['sodium_mg' => 1500]]]);
    logMeal($user, '2026-12-25', MealType::Lunch, [['Plain', 1800, 90]]);

    return $user;
}

it('sums a 7-day range', function () {
    $this->actingAs(trendUser())->get(route('food.trends', ['range' => '7d']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('nutrition/Trends')
            ->where('trends.range', '7d')
            ->where('trends.from', '2026-12-19')
            ->where('trends.to', '2026-12-25')
            ->has('trends.days', 7)
            ->where('trends.days.0.kcal', 2000)
            ->where('trends.loggedDays', 3)
            ->where('trends.averages.kcal', 1767)
            ->where('trends.averages.proteinG', 90)
            ->where('trends.averages.sodiumMg', 2000)
            ->where('trends.averages.sodiumDays', 2)
            ->where('trends.averages.sodiumDaysOver', 1)
            ->where('trends.averages.fibreG', 20)
            ->where('trends.averages.fibreDays', 1)
            ->where('trends.averages.addedSugarG', 30)
            ->where('trends.averages.addedSugarDays', 1)
            ->where('trends.targets.kcal', 2000)
            ->where('trends.limits.addedSugarMaxG', 50));
});

it('does not count sodium exactly at the limit as over', function () {
    $user = trendUser();
    logMeal($user, '2026-12-23', MealType::Lunch, [['Salty', 1000, 50, 0, 0, ['sodium_mg' => 2000]]]);

    $this->actingAs($user)->get(route('food.trends', ['range' => '7d']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.averages.sodiumDays', 3)
            ->where('trends.averages.sodiumDaysOver', 1));
});

it('rounds the protein average to one decimal', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    logMeal($user, '2026-12-24', MealType::Lunch, [['A', 500, 10]]);
    logMeal($user, '2026-12-25', MealType::Lunch, [['B', 500, 10.5]]);

    $this->actingAs($user)->get(route('food.trends', ['range' => '7d']))
        ->assertInertia(fn (Assert $page) => $page->where('trends.averages.proteinG', 10.3));
});

it('falls back to 30 days for an array range', function () {
    $this->actingAs(trendUser())->get('/food/trends?range[]=7d')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('trends.range', '30d'));
});

it('leaves days without food as gaps', function () {
    $this->actingAs(trendUser())->get(route('food.trends', ['range' => '7d']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.days.1', ['date' => '2026-12-20', 'kcal' => null, 'proteinG' => null]));
});

it('defaults to 30 days', function () {
    $user = trendUser();

    foreach ([['range' => 'x'], []] as $query) {
        $this->actingAs($user)->get(route('food.trends', $query))
            ->assertInertia(fn (Assert $page) => $page
                ->where('trends.range', '30d')
                ->has('trends.days', 30)
                ->where('trends.from', '2026-11-26'));
    }

    $this->actingAs($user)->get(route('food.trends', ['range' => '90d']))
        ->assertInertia(fn (Assert $page) => $page->has('trends.days', 90));
});

it("uses the user's today", function () {
    $user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    $this->travelTo('2026-12-24 17:30:00');

    $this->actingAs($user)->get(route('food.trends'))
        ->assertInertia(fn (Assert $page) => $page->where('trends.to', '2026-12-25'));
});

it("only uses the user's own meals", function () {
    $user = trendUser();
    logMeal(User::factory()->create(), '2026-12-22', MealType::Lunch, [['Theirs', 900]]);

    $this->actingAs($user)->get(route('food.trends', ['range' => '7d']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.days.3.date', '2026-12-22')
            ->where('trends.days.3.kcal', null)
            ->where('trends.loggedDays', 3));
});

it('has no targets without a profile', function () {
    $this->actingAs(User::factory()->create())->get(route('food.trends'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.targets', null)
            ->where('trends.limits.addedSugarMaxG', 50)
            ->where('trends.loggedDays', 0)
            ->where('trends.averages.kcal', null));
});
