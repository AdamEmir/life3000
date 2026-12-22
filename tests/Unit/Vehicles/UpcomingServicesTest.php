<?php

use App\Modules\Vehicles\Models\ServiceRecord;
use App\Modules\Vehicles\Models\ServiceRecordItem;
use App\Modules\Vehicles\Models\ServiceType;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\Vehicles\Models\VehicleServiceSchedule;
use App\Modules\Vehicles\Services\UpcomingServices;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

uses(TestCase::class);

/**
 * An unsaved service record with one item of the given type (the unique index on the day is not involved).
 */
function oilRecord(int $id, string $on, int $km, int $typeId): ServiceRecord
{
    $item = (new ServiceRecordItem)->setRawAttributes(['service_type_id' => $typeId]);

    return (new ServiceRecord)->setRawAttributes(['id' => $id, 'serviced_on' => $on, 'odometer_km' => $km])
        ->setRelation('items', new Collection([$item]));
}

it('picks the last service by date, then by the higher km', function () {
    $type = (new ServiceType)->setRawAttributes(['id' => 7, 'user_id' => 1, 'name' => 'Engine oil']);
    $schedule = (new VehicleServiceSchedule)
        ->setRawAttributes(['service_type_id' => 7, 'interval_km' => 10000, 'interval_months' => 6])
        ->setRelation('serviceType', $type);

    $vehicle = (new Vehicle)
        ->setRelation('odometerReadings', new Collection)
        ->setRelation('schedules', new Collection([$schedule]))
        ->setRelation('serviceRecords', new Collection([
            oilRecord(1, '2026-12-10', 50000, 7),
            oilRecord(2, '2026-12-10', 50500, 7),
            oilRecord(3, '2026-11-01', 49000, 7),
        ]));

    $service = app(UpcomingServices::class)->forVehicle($vehicle, CarbonImmutable::parse('2026-12-22'))->services[0];

    expect($service->lastServicedOn)->toBe('2026-12-10')
        ->and($service->lastKm)->toBe(50500);
});
