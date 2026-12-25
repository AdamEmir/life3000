<?php

namespace App\Modules\Vehicles\Models;

use App\Models\User;
use App\Modules\Llm\Services\PhotoStore;
use Carbon\CarbonImmutable;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One of a user's cars.
 *
 * The current odometer is not a column: it comes from odometer readings and service-record km
 * (see OdometerStats), so deleting either can never leave a stale number.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $make
 * @property string|null $model
 * @property int|null $year
 * @property string|null $plate Upper case, single spaces, e.g. "WXY 1234"
 * @property CarbonImmutable|null $road_tax_expires_on When the road tax runs out
 */
#[Fillable(['name', 'make', 'model', 'year', 'plate', 'road_tax_expires_on'])]
#[UseFactory(VehicleFactory::class)]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    /**
     * The database cascade removes the records without model events, so their receipt photos go here; the owner's
     * bell items for this car go too (subject prefix "vehicle:{id}:", or the link exactly "/vehicles/{id}").
     */
    protected static function booted(): void
    {
        static::deleting(function (Vehicle $vehicle) {
            $photos = app(PhotoStore::class);

            foreach ($vehicle->serviceRecords()->whereNotNull('receipt_path')->pluck('receipt_path') as $path) {
                $photos->delete($path);
            }

            $vehicle->user->notifications()
                ->where(fn ($query) => $query->where('data->subject', 'like', "vehicle:{$vehicle->id}:%")
                    ->orWhere('data->url', "/vehicles/{$vehicle->id}"))
                ->delete();
        });
    }

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['year' => 'integer', 'road_tax_expires_on' => 'immutable_date:Y-m-d'];
    }

    /**
     * The user who owns this car.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Odometer readings, at most one per day.
     *
     * @return HasMany<OdometerReading, $this>
     */
    public function odometerReadings(): HasMany
    {
        return $this->hasMany(OdometerReading::class);
    }

    /**
     * Workshop visits, at most one per day.
     *
     * @return HasMany<ServiceRecord, $this>
     */
    public function serviceRecords(): HasMany
    {
        return $this->hasMany(ServiceRecord::class);
    }

    /**
     * The services this car tracks, each with its own interval.
     *
     * @return HasMany<VehicleServiceSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(VehicleServiceSchedule::class);
    }
}
