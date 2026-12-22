<?php

namespace App\Modules\Vehicles\Services;

use App\Modules\Vehicles\Data\ServiceItemInput;
use App\Modules\Vehicles\Data\ServiceRecordInput;
use App\Modules\Vehicles\Models\ServiceRecord;
use App\Modules\Vehicles\Models\ServiceType;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Support\Facades\DB;

/**
 * Saves a service record with its items, and starts tracking services the car did not track yet.
 */
class ServiceRecordWriter
{
    /**
     * Create or update the record, replace its items, and add a schedule (from the type's default intervals) for
     * each item type the car does not track yet; types without any default interval are not tracked. One transaction.
     */
    public function save(Vehicle $vehicle, ?ServiceRecord $record, ServiceRecordInput $input): ServiceRecord
    {
        return DB::transaction(function () use ($vehicle, $record, $input) {
            $fields = [
                'serviced_on' => $input->servicedOn,
                'odometer_km' => $input->odometerKm,
                'workshop' => $input->workshop,
                'total_cost' => $input->totalCost,
                'notes' => $input->notes,
            ];

            if ($record === null) {
                $record = $vehicle->serviceRecords()->create($fields);
            } else {
                $record->update($fields);
                $record->items()->delete();
            }

            foreach ($input->items as $item) {
                $record->items()->create([
                    'service_type_id' => $item->serviceTypeId,
                    'cost' => $item->cost,
                    'notes' => $item->notes,
                ]);
            }

            $this->trackNewTypes($vehicle, array_map(fn (ServiceItemInput $i) => $i->serviceTypeId, $input->items));

            return $record;
        });
    }

    /**
     * Add a schedule for each of the given types the car does not track, when the type has a default interval.
     *
     * @param  list<int>  $typeIds
     */
    private function trackNewTypes(Vehicle $vehicle, array $typeIds): void
    {
        $tracked = $vehicle->schedules()->pluck('service_type_id')->all();
        $new = ServiceType::query()->whereKey(array_diff($typeIds, $tracked))
            ->where(fn ($q) => $q->whereNotNull('default_interval_km')->orWhereNotNull('default_interval_months'))
            ->get();

        foreach ($new as $type) {
            $vehicle->schedules()->create([
                'service_type_id' => $type->id,
                'interval_km' => $type->default_interval_km,
                'interval_months' => $type->default_interval_months,
            ]);
        }
    }
}
