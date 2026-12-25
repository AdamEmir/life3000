<?php

use App\Models\User;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Profile\Models\Profile;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertOk();
});

it('shows the Today page', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
});

it('has no targets or weight for a new user', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->where('day.targets', null)
        ->where('latestWeight', null)
        ->where('weightChange7d', null)
        ->where('insight.status', 'too_few_days')
        ->where('insight.headline', null));
});

it('shows targets, latest weight and the 7-day change', function () {
    $user = User::factory()->create();
    Profile::factory()->for($user)->create(['target_kcal' => 2100, 'target_protein_g' => 140, 'target_carbs_g' => 230, 'target_fat_g' => 58]);
    $user->weightEntries()->create(['measured_on' => '2026-12-14', 'weight_kg' => 80.0]);
    $user->weightEntries()->create(['measured_on' => '2026-12-21', 'weight_kg' => 79.2]);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('day.targets.kcal', 2100)
        ->where('day.targets.proteinG', 140)
        ->where('day.targets.carbsG', 230)
        ->where('day.targets.fatG', 58)
        ->where('latestWeight', ['date' => '2026-12-21', 'weightKg' => 79.2])
        ->where('weightChange7d', -0.8));
});

it('uses the newest entry at least 7 days before the latest for the change', function () {
    $user = User::factory()->create();
    $user->weightEntries()->create(['measured_on' => '2026-12-10', 'weight_kg' => 81.0]);
    $user->weightEntries()->create(['measured_on' => '2026-12-13', 'weight_kg' => 80.0]);
    $user->weightEntries()->create(['measured_on' => '2026-12-18', 'weight_kg' => 79.5]);
    $user->weightEntries()->create(['measured_on' => '2026-12-21', 'weight_kg' => 79.0]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('weightChange7d', -1));
});

it('has no 7-day change without an entry old enough', function () {
    $user = User::factory()->create();
    $user->weightEntries()->create(['measured_on' => '2026-12-18', 'weight_kg' => 79.5]);
    $user->weightEntries()->create(['measured_on' => '2026-12-21', 'weight_kg' => 79.0]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('weightChange7d', null)->where('latestWeight.weightKg', 79));
});

it('never shows another user\'s data', function () {
    $other = User::factory()->create();
    Profile::factory()->for($other)->create();
    $other->weightEntries()->create(['measured_on' => '2026-12-21', 'weight_kg' => 90.0]);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('day.targets', null)->where('latestWeight', null));
});

it('shows the most urgent car service', function () {
    $this->travelTo('2026-12-22 04:00:00');
    $user = User::factory()->create();
    carWithOil($user, '2026-12-22', 49500, ['2026-10-01', 40000], 'Axia');
    $overdue = carWithOil($user, '2026-12-22', 41000, ['2026-05-01', 40000], 'Bezza');

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('nextService.vehicleId', $overdue->id)
        ->where('nextService.vehicleName', 'Bezza')
        ->where('nextService.service.status', 'overdue')
        ->where('nextService.service.name', 'Engine oil'));
});

it('skips cars with no history', function () {
    $this->travelTo('2026-12-22 04:00:00');
    $user = User::factory()->create();
    carWithOil($user, '2026-12-22', 20000, null, 'Axia');

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('nextService', null)->where('hasVehicles', true));

    carWithOil($user, '2026-12-22', 45500, ['2026-12-01', 45000], 'Bezza');

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('nextService.vehicleName', 'Bezza')
        ->where('nextService.service.status', 'ok'));
});

it('has no car service without cars', function () {
    $this->travelTo('2026-12-22 04:00:00');
    $user = User::factory()->create();
    carWithOil(User::factory()->create(), '2026-12-22', 41000, ['2026-05-01', 40000]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('nextService', null)->where('hasVehicles', false));
});

it('shows what was eaten today against the targets', function () {
    $this->travelTo('2026-12-22 04:00:00');
    $user = User::factory()->create();
    Profile::factory()->for($user)->create(['target_kcal' => 2100, 'target_protein_g' => 140, 'target_carbs_g' => 230, 'target_fat_g' => 58]);
    logMeal($user, '2026-12-22', MealType::Lunch, [['Nasi lemak', 650], ['Teh tarik', 120]]);
    logMeal($user, '2026-12-22', MealType::Breakfast, [['Roti canai', 360]]);
    logMeal($user, '2026-12-21', MealType::Dinner, [['Nasi goreng', 800]]);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('day.eaten.kcal', 1130)
        ->where('day.remaining.kcal', 970)
        ->where('day.kcalPercent', 54)
        ->has('meals', 2)
        ->where('meals.0.mealType', 'breakfast'));
});

it("counts meals on the user's own day", function () {
    $this->travelTo('2026-12-21 16:30:00'); // 00:30 on 22 Dec in Kuala Lumpur
    $user = User::factory()->create();
    logMeal($user, '2026-12-22', MealType::Breakfast, [['Roti canai', 360]]);
    logMeal($user, '2026-12-21', MealType::Dinner, [['Nasi goreng', 800]]);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('day.eaten.kcal', 360)
        ->has('meals', 1));
});

it("never counts another user's meals", function () {
    $this->travelTo('2026-12-22 04:00:00');
    logMeal(User::factory()->create(), '2026-12-22', MealType::Lunch, [['Nasi lemak', 650]]);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('day.eaten.kcal', 0)
        ->where('meals', []));
});

it('shows the streak and this week', function () {
    $this->travelTo('2026-12-25 12:00:00');
    $user = User::factory()->create(['timezone' => 'UTC']);
    foreach (['2026-12-21', '2026-12-23', '2026-12-24', '2026-12-25'] as $date) {
        logMeal($user, $date, MealType::Lunch, [['Nasi', 500]]);
    }

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('streak', 3)
        ->where('today', '2026-12-25')
        ->where('loggedDates', ['2026-12-21', '2026-12-23', '2026-12-24', '2026-12-25']));
});
