<?php

use App\Models\User;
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
        ->where('targets', null)
        ->where('latestWeight', null)
        ->where('weightChange7d', null));
});

it('shows targets, latest weight and the 7-day change', function () {
    $user = User::factory()->create();
    Profile::factory()->for($user)->create(['target_kcal' => 2100, 'target_protein_g' => 140, 'target_carbs_g' => 230, 'target_fat_g' => 58]);
    $user->weightEntries()->create(['measured_on' => '2026-12-14', 'weight_kg' => 80.0]);
    $user->weightEntries()->create(['measured_on' => '2026-12-21', 'weight_kg' => 79.2]);

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('targets.kcal', 2100)
        ->where('targets.proteinG', 140)
        ->where('targets.carbsG', 230)
        ->where('targets.fatG', 58)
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
        ->assertInertia(fn (Assert $page) => $page->where('targets', null)->where('latestWeight', null));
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
