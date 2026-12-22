<?php

use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 04:00:00'); // 12:00 in Kuala Lumpur
});

it('logs a reading and same-day logs replace it', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 45000);

    $this->actingAs($user)->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-22', 'km' => 46000])->assertRedirect();
    $this->actingAs($user)->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-22', 'km' => 46100])->assertRedirect();

    expect($vehicle->odometerReadings()->whereDate('read_on', '2026-12-22')->pluck('km')->all())->toBe([46100]);
});

it('accepts thousands separators', function (string $typed) {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 45000);

    $this->actingAs($user)
        ->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-22', 'km' => $typed])
        ->assertSessionHasNoErrors();

    expect($vehicle->odometerReadings()->whereDate('read_on', '2026-12-22')->value('km'))->toBe(52300);
})->with(['52,300', '52.300', '52 300', '52300']);

it('refuses a reading lower than an earlier one', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 50000);

    $this->actingAs($user)
        ->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-22', 'km' => '4,500'])
        ->assertSessionHasErrors(['km' => 'Must be at least 50,000 km: that was recorded on Dec 1, 2026.']);

    expect($vehicle->odometerReadings()->count())->toBe(1);
});

it('refuses a reading lower than an earlier service', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-11-01', 40000, ['2026-12-10', 50000]);

    $this->actingAs($user)
        ->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-22', 'km' => 49000])
        ->assertSessionHasErrors(['km' => 'Must be at least 50,000 km: that was recorded on Dec 10, 2026.']);
});

it('names the conflicting date the way the page shows it, in Malay too', function () {
    $user = User::factory()->create(['locale' => 'ms']);
    $vehicle = carWithOil($user, '2026-08-22', 50000);

    $this->actingAs($user)
        ->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-22', 'km' => 49000])
        ->assertSessionHasErrors(['km' => 'Mesti sekurang-kurangnya 50,000 km: nilai itu direkodkan pada 22 Ogo 2026.']);
});

it('refuses a reading higher than a later one', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-22', 50000);

    $this->actingAs($user)
        ->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-01', 'km' => 51000])
        ->assertSessionHasErrors(['km' => 'Must be at most 50,000 km: that was recorded on Dec 22, 2026.']);
});

it('refuses a future date', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 45000);

    $this->actingAs($user)
        ->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-23', 'km' => 46000])
        ->assertSessionHasErrors('read_on');
});

it('deletes a reading', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 45000);
    $otherCar = carWithOil($user, '2026-12-01', 10000, null, 'Axia');
    $reading = $vehicle->odometerReadings()->firstOrFail();

    $this->actingAs($user)
        ->delete(route('vehicles.odometer.destroy', [$otherCar->id, $reading->id]))
        ->assertNotFound();

    $this->actingAs($user)
        ->delete(route('vehicles.odometer.destroy', [$vehicle->id, $reading->id]))
        ->assertRedirect();

    expect($vehicle->odometerReadings()->count())->toBe(0);
});

it('refuses a reading far from a service on the same day', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 40000, ['2026-12-22', 45000]);

    $this->actingAs($user)
        ->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-22', 'km' => '41,000'])
        ->assertSessionHasErrors(['km' => 'Must be close to 45,000 km: that was recorded on Dec 22, 2026.']);

    $this->actingAs($user)
        ->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-22', 'km' => '45,100'])
        ->assertSessionHasNoErrors();
});

it('still replaces a same-day reading freely', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-22', 45000);

    $this->actingAs($user)
        ->post(route('vehicles.odometer.store', $vehicle->id), ['read_on' => '2026-12-22', 'km' => '47,000'])
        ->assertSessionHasNoErrors();

    expect($vehicle->odometerReadings()->pluck('km')->all())->toBe([47000]);
});
