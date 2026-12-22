<?php

namespace App\Modules\Vehicles\Models;

use Carbon\CarbonImmutable;
use Database\Factories\OdometerReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An odometer reading; one per car per day.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property CarbonImmutable $read_on Local date of the reading
 * @property int $km
 */
#[Fillable(['read_on', 'km'])]
#[UseFactory(OdometerReadingFactory::class)]
class OdometerReading extends Model
{
    /** @use HasFactory<OdometerReadingFactory> */
    use HasFactory;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'read_on' => 'immutable_date:Y-m-d',
            'km' => 'integer',
        ];
    }

    /**
     * The car this reading belongs to.
     *
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
