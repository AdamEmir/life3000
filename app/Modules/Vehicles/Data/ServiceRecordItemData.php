<?php

namespace App\Modules\Vehicles\Data;

use App\Modules\Vehicles\Models\ServiceRecordItem;

/**
 * One service done in a visit, as listed in the history.
 */
final readonly class ServiceRecordItemData
{
    /**
     * @param  int  $serviceTypeId  Service type id
     * @param  string  $name  Name in the user's language
     * @param  float|null  $cost  MYR
     * @param  string|null  $notes  Free text
     */
    public function __construct(
        public int $serviceTypeId,
        public string $name,
        public ?float $cost,
        public ?string $notes,
    ) {}

    /**
     * Build from an item with its serviceType loaded.
     */
    public static function fromItem(ServiceRecordItem $item): self
    {
        return new self(
            $item->service_type_id,
            $item->serviceType->displayName(),
            $item->cost === null ? null : (float) $item->cost,
            $item->notes,
        );
    }
}
