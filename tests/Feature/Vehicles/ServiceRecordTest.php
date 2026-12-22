<?php

use App\Models\User;
use App\Modules\Vehicles\Models\ServiceRecord;
use App\Modules\Vehicles\Models\ServiceRecordItem;
use App\Modules\Vehicles\Models\ServiceType;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 04:00:00'); // 12:00 in Kuala Lumpur
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function servicePayload(array $overrides = []): array
{
    return [
        'serviced_on' => '2026-12-22',
        'odometer_km' => '50,000',
        'items' => [['service_type_id' => catalogueType('engine_oil')->id]],
        ...$overrides,
    ];
}

it('logs a service with items', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload([
        'workshop' => 'Bengkel Ali',
        'total_cost' => 'RM 1,250.50',
        'items' => [
            ['service_type_id' => catalogueType('engine_oil')->id, 'cost' => '180,50'],
            ['service_type_id' => catalogueType('oil_filter')->id],
        ],
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $record = $vehicle->serviceRecords()->with('items')->firstOrFail();
    expect($record->total_cost)->toBe('1250.50')
        ->and($record->odometer_km)->toBe(50000)
        ->and($record->workshop)->toBe('Bengkel Ali')
        ->and($record->items)->toHaveCount(2)
        ->and($record->items->firstWhere('service_type_id', catalogueType('engine_oil')->id)->cost)->toBe('180.50');

    $this->actingAs($user)->get(route('vehicles.show', $vehicle->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('upcoming', fn ($upcoming) => collect($upcoming)->contains(
                fn ($s) => $s['name'] === 'Engine oil' && $s['dueKm'] === 60000 && $s['status'] === 'ok'))
            ->has('records.data', 1)
            ->where('records.data.0.totalCost', 1250.5)
            ->where('records.data.0.items', fn ($items) => count($items) === 2));
});

it('reads ringgit amounts', function (string $typed, string $stored) {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);

    $this->actingAs($user)
        ->post(route('vehicles.records.store', $vehicle->id), servicePayload(['total_cost' => $typed]))
        ->assertSessionHasNoErrors();

    expect($vehicle->serviceRecords()->value('total_cost'))->toBe($stored);
})->with([
    ['RM 1,250.50', '1250.50'],
    ['1250', '1250.00'],
    ['180,50', '180.50'],
    ['rm 99', '99.00'],
    ['1,250', '1250.00'],
]);

it('refuses costs with more than 2 decimal places', function (string $locale, string $total, string $item) {
    $user = User::factory()->create(['locale' => $locale]);
    $vehicle = carWithOil($user, '2026-12-01', 49000);

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload([
        'total_cost' => '180.555',
        'items' => [['service_type_id' => catalogueType('engine_oil')->id, 'cost' => 'RM 1,250.505']],
    ]))->assertSessionHasErrors(['total_cost' => $total, 'items.0.cost' => $item]);

    expect(ServiceRecord::count())->toBe(0);
})->with([
    ['en', 'The total cost can have at most 2 decimal places.', 'The cost can have at most 2 decimal places.'],
    ['ms', 'Ruangan jumlah kos boleh mempunyai paling banyak 2 tempat perpuluhan.', 'Ruangan kos boleh mempunyai paling banyak 2 tempat perpuluhan.'],
]);

it('totals item costs when no total is given', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload([
        'items' => [
            ['service_type_id' => catalogueType('engine_oil')->id, 'cost' => '150'],
            ['service_type_id' => catalogueType('oil_filter')->id, 'cost' => '25.50'],
        ],
    ]));

    $this->actingAs($user)->get(route('vehicles.show', $vehicle->id))
        ->assertInertia(fn (Assert $page) => $page->where('records.data.0.totalCost', 175.5));
});

it('allows one service per car per day', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload());
    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload())
        ->assertSessionHasErrors(['serviced_on' => 'There is already a service on this day. Add the items to it instead.']);

    expect($vehicle->serviceRecords()->count())->toBe(1);
});

it('starts tracking a new service type with its defaults', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $plugs = catalogueType('spark_plugs');

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload([
        'items' => [['service_type_id' => $plugs->id]],
    ]))->assertSessionHasNoErrors();

    $schedule = $vehicle->schedules()->where('service_type_id', $plugs->id)->firstOrFail();
    expect([$schedule->interval_km, $schedule->interval_months])->toBe([40000, 36]);
});

it('does not track a custom type without an interval', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $wash = ServiceType::factory()->for($user)->create(['name' => 'Car wash', 'default_interval_months' => null]);

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload([
        'items' => [['service_type_id' => $wash->id]],
    ]))->assertSessionHasNoErrors();

    expect($vehicle->schedules()->where('service_type_id', $wash->id)->exists())->toBeFalse();
});

it('refuses another user\'s service type', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $theirs = ServiceType::factory()->for(User::factory())->create();

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload([
        'items' => [['service_type_id' => $theirs->id]],
    ]))->assertSessionHasErrors('items.0.service_type_id');

    expect(ServiceRecord::count())->toBe(0);
});

it('refuses duplicate and missing items', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $oil = catalogueType('engine_oil')->id;

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload([
        'items' => [['service_type_id' => $oil], ['service_type_id' => $oil]],
    ]))->assertSessionHasErrors('items.1.service_type_id');

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload(['items' => []]))
        ->assertSessionHasErrors('items');

    expect(ServiceRecord::count())->toBe(0);
});

it('refuses a service km below an earlier point', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 50000);

    $this->actingAs($user)
        ->post(route('vehicles.records.store', $vehicle->id), servicePayload(['odometer_km' => 49000]))
        ->assertSessionHasErrors(['odometer_km' => 'Must be at least 50,000 km: that was recorded on Dec 1, 2026.']);
});

it('editing a record does not conflict with itself', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000, ['2026-12-10', 49500]);
    $record = $vehicle->serviceRecords()->firstOrFail();

    $this->actingAs($user)->put(route('vehicles.records.update', [$vehicle->id, $record->id]), [
        'serviced_on' => '2026-12-10',
        'odometer_km' => 49500,
        'workshop' => 'Bengkel Ali',
        'items' => [['service_type_id' => catalogueType('tyre_rotation')->id, 'cost' => 40]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $record->refresh();
    expect($record->workshop)->toBe('Bengkel Ali')
        ->and($record->items()->pluck('service_type_id')->all())->toBe([catalogueType('tyre_rotation')->id]);
});

it('deletes a record', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000, ['2026-12-10', 49500]);
    $record = $vehicle->serviceRecords()->firstOrFail();

    $this->actingAs($user)->delete(route('vehicles.records.destroy', [$vehicle->id, $record->id]))->assertRedirect();

    expect(ServiceRecord::count())->toBe(0)
        ->and(ServiceRecordItem::count())->toBe(0);

    $this->actingAs($user)->get(route('vehicles.show', $vehicle->id))
        ->assertInertia(fn (Assert $page) => $page->where('vehicle.currentKm', 49000));
});

it('cannot reach another user record', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $vehicle = carWithOil($owner, '2026-12-01', 49000, ['2026-12-10', 49500]);
    $record = $vehicle->serviceRecords()->firstOrFail();
    $otherOwnCar = carWithOil($owner, '2026-12-01', 1000, null, 'Axia');

    $this->actingAs($other)->post(route('vehicles.records.store', $vehicle->id), servicePayload())->assertNotFound();
    $this->actingAs($other)->put(route('vehicles.records.update', [$vehicle->id, $record->id]), servicePayload())->assertNotFound();
    $this->actingAs($other)->delete(route('vehicles.records.destroy', [$vehicle->id, $record->id]))->assertNotFound();
    $this->actingAs($owner)->delete(route('vehicles.records.destroy', [$otherOwnCar->id, $record->id]))->assertNotFound();

    expect(ServiceRecord::count())->toBe(1);
});

it('refuses a service km far from a reading on the same day', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-22', 45000);

    $this->actingAs($user)
        ->post(route('vehicles.records.store', $vehicle->id), servicePayload(['odometer_km' => '4,500']))
        ->assertSessionHasErrors(['odometer_km' => 'Must be close to 45,000 km: that was recorded on Dec 22, 2026.']);

    $this->actingAs($user)
        ->post(route('vehicles.records.store', $vehicle->id), servicePayload(['odometer_km' => '45,200']))
        ->assertSessionHasNoErrors();
});

it('treats a cost of just RM as no cost', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), servicePayload([
        'total_cost' => 'RM',
        'items' => [['service_type_id' => catalogueType('engine_oil')->id, 'cost' => 'RM']],
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $record = $vehicle->serviceRecords()->with('items')->firstOrFail();
    expect($record->total_cost)->toBeNull()
        ->and($record->items->first()->cost)->toBeNull();
});
