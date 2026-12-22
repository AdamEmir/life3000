<?php

use App\Models\User;
use App\Modules\Vehicles\Models\ServiceType;

beforeEach(fn () => $this->withoutVite());

it('overrides intervals per car', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $oil = catalogueType('engine_oil');

    $this->actingAs($user)
        ->put(route('vehicles.schedules.update', [$vehicle->id, $oil->id]), ['interval_km' => '5,000', 'interval_months' => ''])
        ->assertRedirect()->assertSessionHasNoErrors();

    $schedule = $vehicle->schedules()->where('service_type_id', $oil->id)->firstOrFail();
    expect([$schedule->interval_km, $schedule->interval_months])->toBe([5000, null])
        ->and($vehicle->schedules()->count())->toBe(1);
});

it('needs at least one interval', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);

    $this->actingAs($user)
        ->put(route('vehicles.schedules.update', [$vehicle->id, catalogueType('engine_oil')->id]), ['interval_km' => '', 'interval_months' => ''])
        ->assertSessionHasErrors(['interval_km', 'interval_months']);

    $this->actingAs($user)
        ->put(route('vehicles.schedules.update', [$vehicle->id, catalogueType('engine_oil')->id]), ['interval_km' => 100, 'interval_months' => 121])
        ->assertSessionHasErrors(['interval_km', 'interval_months']);
});

it('tracks a new type and untracks one', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000, ['2026-12-10', 49500]);
    $coolant = catalogueType('coolant');
    $oil = catalogueType('engine_oil');

    $this->actingAs($user)
        ->put(route('vehicles.schedules.update', [$vehicle->id, $coolant->id]), ['interval_km' => 40000, 'interval_months' => 24])
        ->assertRedirect();
    expect($vehicle->schedules()->where('service_type_id', $coolant->id)->exists())->toBeTrue();

    $this->actingAs($user)->delete(route('vehicles.schedules.destroy', [$vehicle->id, $oil->id]))->assertRedirect();
    expect($vehicle->schedules()->where('service_type_id', $oil->id)->exists())->toBeFalse()
        ->and($vehicle->serviceRecords()->count())->toBe(1);
});

it('cannot touch another user car or type', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $theirType = ServiceType::factory()->for($other)->create();
    $oil = catalogueType('engine_oil');

    $this->actingAs($other)->put(route('vehicles.schedules.update', [$vehicle->id, $oil->id]), ['interval_km' => 5000])->assertNotFound();
    $this->actingAs($other)->delete(route('vehicles.schedules.destroy', [$vehicle->id, $oil->id]))->assertNotFound();
    $this->actingAs($user)->put(route('vehicles.schedules.update', [$vehicle->id, $theirType->id]), ['interval_km' => 5000])->assertNotFound();

    expect($vehicle->schedules()->firstOrFail()->interval_km)->toBe(10000);
});
