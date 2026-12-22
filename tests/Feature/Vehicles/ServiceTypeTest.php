<?php

use App\Models\User;
use App\Modules\Vehicles\Models\ServiceType;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

it('adds a custom service type', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $carA = carWithOil($a, '2026-12-01', 49000);
    $carB = carWithOil($b, '2026-12-01', 49000);

    $this->actingAs($a)
        ->post(route('service-types.store'), ['name' => 'Wiper blades', 'default_interval_months' => 12])
        ->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($a)->get(route('vehicles.show', $carA->id))->assertInertia(fn (Assert $page) => $page
        ->has('serviceTypes', 15)
        ->where('serviceTypes.14.name', 'Wiper blades')
        ->where('serviceTypes.14.isCustom', true)
        ->where('serviceTypes.14.defaultIntervalMonths', 12));

    $this->actingAs($b)->get(route('vehicles.show', $carB->id))->assertInertia(fn (Assert $page) => $page
        ->has('serviceTypes', 14));
});

it('refuses a duplicate name', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('service-types.store'), ['name' => 'Wiper blades']);
    $this->actingAs($user)->post(route('service-types.store'), ['name' => 'Wiper blades'])
        ->assertSessionHasErrors(['name' => 'This service is already in the list.']);

    expect($user->serviceTypes()->count())->toBe(1);
});

it('refuses a name already in the catalogue or among your types, in any case', function (string $locale, string $name, string $message) {
    $user = User::factory()->create(['locale' => $locale]);
    ServiceType::factory()->for($user)->create(['name' => 'Wiper blades']);

    $this->actingAs($user)->post(route('service-types.store'), ['name' => $name])
        ->assertSessionHasErrors(['name' => $message]);

    expect($user->serviceTypes()->count())->toBe(1);
})->with([
    ['en', 'Engine oil', 'This service is already in the list.'],
    ['en', 'engine OIL', 'This service is already in the list.'],
    ['en', 'wiper BLADES', 'This service is already in the list.'],
    ['ms', 'minyak enjin', 'Servis ini sudah ada dalam senarai.'],
    ['ms', 'Engine oil', 'Servis ini sudah ada dalam senarai.'],
]);

it('allows a name another user has', function () {
    ServiceType::factory()->for(User::factory())->create(['name' => 'Wiper blades']);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('service-types.store'), ['name' => 'Wiper blades'])
        ->assertSessionHasNoErrors();
});

it('deletes an unused custom type but not one in use', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $unused = ServiceType::factory()->for($user)->create();
    $used = ServiceType::factory()->for($user)->create();
    $vehicle->serviceRecords()->create(['serviced_on' => '2026-12-10', 'odometer_km' => 49500])
        ->items()->create(['service_type_id' => $used->id]);

    $this->actingAs($user)->delete(route('service-types.destroy', $unused->id))->assertRedirect();
    $this->actingAs($user)->delete(route('service-types.destroy', $used->id))
        ->assertSessionHasErrors(['service_type' => 'This service is used in your history.']);

    expect(ServiceType::find($unused->id))->toBeNull()
        ->and(ServiceType::find($used->id))->not->toBeNull();
});

it('cannot delete a catalogue or another user type', function () {
    $user = User::factory()->create();
    $theirs = ServiceType::factory()->for(User::factory())->create();

    $this->actingAs($user)->delete(route('service-types.destroy', catalogueType('engine_oil')->id))->assertNotFound();
    $this->actingAs($user)->delete(route('service-types.destroy', $theirs->id))->assertNotFound();

    expect(ServiceType::count())->toBe(15);
});
