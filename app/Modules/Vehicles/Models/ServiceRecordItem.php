<?php

namespace App\Modules\Vehicles\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One service done in a visit (e.g. engine oil), with its own optional cost.
 *
 * @property int $id
 * @property int $service_record_id
 * @property int $service_type_id
 * @property string|null $cost decimal(10,2) in MYR
 * @property string|null $notes
 * @property-read ServiceType $serviceType
 */
#[Fillable(['service_type_id', 'cost', 'notes'])]
class ServiceRecordItem extends Model
{
    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['cost' => 'decimal:2'];
    }

    /**
     * The visit this item belongs to.
     *
     * @return BelongsTo<ServiceRecord, $this>
     */
    public function record(): BelongsTo
    {
        return $this->belongsTo(ServiceRecord::class, 'service_record_id');
    }

    /**
     * The service done.
     *
     * @return BelongsTo<ServiceType, $this>
     */
    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }
}
