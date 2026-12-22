<?php

use App\Models\User;
use App\Modules\Vehicles\Models\OdometerReading;
use App\Modules\Vehicles\Models\Vehicle;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 04:00:00'); // 12:00 in Kuala Lumpur
});

it('adds a car with its first reading and default schedules', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('vehicles.store'), [
        'name' => 'Myvi',
        'plate' => ' wxy  1234 ',
        'odometer_km' => '45,000',
    ]);

    $vehicle = $user->vehicles()->firstOrFail();
    $response->assertRedirect(route('vehicles.show', $vehicle->id));

    expect($vehicle->plate)->toBe('WXY 1234')
        ->and($vehicle->odometerReadings()->get()->map(fn ($r) => [$r->read_on->toDateString(), $r->km])->all())
        ->toBe([['2026-12-22', 45000]])
        ->and($vehicle->schedules()->count())->toBe(5);

    $oil = $vehicle->schedules()->where('service_type_id', catalogueType('engine_oil')->id)->firstOrFail();
    expect([$oil->interval_km, $oil->interval_months])->toBe([10000, 6]);
});

it('lists cars with their most urgent status', function () {
    $user = User::factory()->create();
    carWithOil($user, '2026-12-22', 49500, ['2026-10-01', 40000], 'Axia');
    carWithOil($user, '2026-12-22', 20000, null, 'Bezza');

    $this->actingAs($user)->get(route('vehicles.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vehicles/Index')
            ->where('today', '2026-12-22')
            ->has('vehicles', 2)
            ->where('vehicles.0.name', 'Axia')
            ->where('vehicles.0.status', 'due_soon')
            ->where('vehicles.0.currentKm', 49500)
            ->where('vehicles.0.next.name', 'Engine oil')
            ->where('vehicles.0.next.dueKm', 50000)
            ->where('vehicles.1.name', 'Bezza')
            ->where('vehicles.1.status', 'unknown')
            ->where('vehicles.1.next', null));
});

it('shows a car with its upcoming services', function () {
    $user = User::factory()->create(['locale' => 'ms']);
    $this->actingAs($user)->post(route('vehicles.store'), ['name' => 'Myvi', 'odometer_km' => 45000]);
    $vehicle = $user->vehicles()->firstOrFail();

    $this->actingAs($user)->get(route('vehicles.show', $vehicle->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vehicles/Show')
            ->where('vehicle.id', $vehicle->id)
            ->where('vehicle.currentKm', 45000)
            ->where('vehicle.kmPerDay', null)
            ->has('upcoming', 5)
            ->where('upcoming.0.status', 'unknown')
            ->has('readings', 1)
            ->where('readings.0.km', 45000)
            ->has('serviceTypes', 14)
            ->where('serviceTypes', fn ($types) => collect($types)->contains('name', 'Minyak enjin'))
            ->where('today', '2026-12-22'));
});

it('validates a car', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('vehicles.store'), ['name' => '', 'year' => 1900, 'odometer_km' => -1])
        ->assertSessionHasErrors(['name', 'year', 'odometer_km']);

    $this->actingAs($user)
        ->post(route('vehicles.store'), ['name' => 'Myvi', 'year' => 2028, 'odometer_km' => 2000001])
        ->assertSessionHasErrors(['year', 'odometer_km']);

    expect(Vehicle::count())->toBe(0);
});

it('updates and deletes a car', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-22', 45000);

    $this->actingAs($user)
        ->put(route('vehicles.update', $vehicle->id), ['name' => 'Wife\'s Myvi', 'make' => 'Perodua', 'year' => 2019])
        ->assertRedirect();
    expect($vehicle->fresh()->name)->toBe('Wife\'s Myvi')
        ->and($vehicle->fresh()->make)->toBe('Perodua');

    $this->actingAs($user)->delete(route('vehicles.destroy', $vehicle->id))
        ->assertRedirect(route('vehicles.index'));
    expect(Vehicle::count())->toBe(0)
        ->and(OdometerReading::count())->toBe(0);
});

it('cannot reach another user car', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $vehicle = carWithOil($owner, '2026-12-20', 45000);
    $reading = $vehicle->odometerReadings()->firstOrFail();

    $this->actingAs($other)->get(route('vehicles.show', $vehicle->id))->assertNotFound();
    $this->actingAs($other)->put(route('vehicles.update', $vehicle->id), ['name' => 'Mine'])->assertNotFound();
    $this->actingAs($other)->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-22', 'km' => 46000])->assertNotFound();
    $this->actingAs($other)->delete(route('vehicles.odometer.destroy', [$vehicle->id, $reading->id]))->assertNotFound();
    $this->actingAs($other)->delete(route('vehicles.destroy', $vehicle->id))->assertNotFound();

    expect($vehicle->fresh()->name)->toBe('Myvi')
        ->and($vehicle->odometerReadings()->count())->toBe(1);
});
