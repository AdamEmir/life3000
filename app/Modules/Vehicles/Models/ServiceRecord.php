<?php

namespace App\Modules\Vehicles\Models;

use App\Modules\Llm\Services\PhotoStore;
use App\Modules\Vehicles\Enums\ServiceRecordSource;
use Carbon\CarbonImmutable;
use Database\Factories\ServiceRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One workshop visit; at most one per car per day.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property CarbonImmutable $serviced_on Local date of the visit
 * @property int $odometer_km
 * @property string|null $workshop
 * @property string|null $total_cost decimal(10,2) in MYR, e.g. "1250.50"
 * @property string|null $notes
 * @property string|null $receipt_path Private-disk path of the receipt photo (M5)
 * @property ServiceRecordSource $source
 * @property-read Collection<int, ServiceRecordItem> $items
 */
#[Fillable(['serviced_on', 'odometer_km', 'workshop', 'total_cost', 'notes', 'source', 'receipt_path'])]
#[UseFactory(ServiceRecordFactory::class)]
class ServiceRecord extends Model
{
    /** @use HasFactory<ServiceRecordFactory> */
    use HasFactory;

    /**
     * Delete the receipt photo together with the record.
     */
    protected static function booted(): void
    {
        static::deleted(fn (ServiceRecord $record) => app(PhotoStore::class)->delete($record->receipt_path));
    }

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'serviced_on' => 'immutable_date:Y-m-d',
            'odometer_km' => 'integer',
            'total_cost' => 'decimal:2',
            'source' => ServiceRecordSource::class,
        ];
    }

    /**
     * The car serviced.
     *
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * The services done in this visit.
     *
     * @return HasMany<ServiceRecordItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ServiceRecordItem::class);
    }
}
