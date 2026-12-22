<?php

namespace App\Modules\Vehicles\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A service a car tracks, with this car's own interval (at least one of km or months).
 *
 * @property int $id
 * @property int $vehicle_id
 * @property int $service_type_id
 * @property int|null $interval_km
 * @property int|null $interval_months
 * @property-read ServiceType $serviceType
 */
#[Fillable(['service_type_id', 'interval_km', 'interval_months'])]
class VehicleServiceSchedule extends Model
{
    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval_km' => 'integer',
            'interval_months' => 'integer',
        ];
    }

    /**
     * The car.
     *
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * The service tracked.
     *
     * @return BelongsTo<ServiceType, $this>
     */
    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }
}
