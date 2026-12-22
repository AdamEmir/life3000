<?php

use App\Models\User;
use App\Modules\Vehicles\Models\OdometerReading;
use App\Modules\Vehicles\Models\ServiceRecord;
use App\Modules\Vehicles\Models\ServiceRecordItem;
use App\Modules\Vehicles\Models\ServiceType;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\Vehicles\Models\VehicleServiceSchedule;
use Illuminate\Support\Facades\DB;

it('seeds the service catalogue', function () {
    expect(ServiceType::catalogue()->count())->toBe(14);

    $oil = ServiceType::catalogue()->where('key', 'engine_oil')->firstOrFail();
    expect($oil->default_interval_km)->toBe(10000)
        ->and($oil->default_interval_months)->toBe(6)
        ->and($oil->tracked_by_default)->toBeTrue();

    $battery = ServiceType::catalogue()->where('key', 'battery')->firstOrFail();
    expect($battery->default_interval_km)->toBeNull()
        ->and($battery->default_interval_months)->toBe(24);

    expect(ServiceType::catalogue()->where('tracked_by_default', true)->orderBy('id')->pluck('key')->all())
        ->toBe(['engine_oil', 'oil_filter', 'air_filter', 'tyre_rotation', 'battery']);
});

it('has a Malay name for every catalogue service', function () {
    foreach (ServiceType::catalogue()->pluck('name') as $name) {
        expect(__($name, [], 'ms'))->not->toBe($name);
    }
});

it('deleting a user removes their cars and history', function () {
    $user = User::factory()->create();
    $vehicle = Vehicle::factory()->for($user)->create();
    OdometerReading::factory()->for($vehicle)->create();
    $oil = ServiceType::catalogue()->where('key', 'engine_oil')->firstOrFail();
    $vehicle->schedules()->create(['service_type_id' => $oil->id, 'interval_km' => 10000, 'interval_months' => 6]);
    $record = ServiceRecord::factory()->for($vehicle)->create();
    $record->items()->create(['service_type_id' => $oil->id, 'cost' => 180]);
    ServiceType::factory()->for($user)->create();

    $user->delete();

    expect(Vehicle::count())->toBe(0)
        ->and(OdometerReading::count())->toBe(0)
        ->and(VehicleServiceSchedule::count())->toBe(0)
        ->and(ServiceRecord::count())->toBe(0)
        ->and(ServiceRecordItem::count())->toBe(0)
        ->and(ServiceType::count())->toBe(14);
});

it('shows each user only the catalogue and their own types', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    ServiceType::factory()->for($a)->create(['name' => 'Wiper blades']);
    ServiceType::factory()->for($b)->create(['name' => 'Wiper blades']);

    expect(ServiceType::visibleTo($a)->count())->toBe(15)
        ->and($a->serviceTypes()->count())->toBe(1);
});

it('translates catalogue names but not custom ones', function () {
    app()->setLocale('ms');
    $oil = ServiceType::catalogue()->where('key', 'engine_oil')->firstOrFail();
    $custom = ServiceType::factory()->for(User::factory())->create(['name' => 'Engine oil']);

    expect($oil->displayName())->toBe('Minyak enjin')
        ->and($custom->displayName())->toBe('Engine oil');
});

it('deleting a user removes a custom service type used in their history', function () {
    $user = User::factory()->create();
    $vehicle = Vehicle::factory()->for($user)->create();
    $wipers = ServiceType::factory()->for($user)->create(['name' => 'Wipers']);
    ServiceRecord::factory()->for($vehicle)->create()->items()->create(['service_type_id' => $wipers->id]);

    $user->delete();
    // The foreign key is checked at commit; the test transaction never commits, so check it now.
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

    expect(ServiceType::count())->toBe(14)
        ->and(ServiceRecordItem::count())->toBe(0);
});
