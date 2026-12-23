<?php

namespace App\Modules\Vehicles\Data;

use App\Modules\Vehicles\Models\ServiceRecord;

/**
 * One workshop visit, as listed in a car's service history.
 */
final readonly class ServiceRecordData
{
    /**
     * @param  int  $id  Record id (for edit and delete)
     * @param  string  $servicedOn  Y-m-d
     * @param  int  $odometerKm  Odometer at the visit
     * @param  string|null  $workshop  Where it was done
     * @param  float|null  $totalCost  MYR: the stored total, else the sum of item costs, else null
     * @param  string|null  $notes  Free text
     * @param  string  $source  manual or receipt_ai
     * @param  bool  $hasReceipt  A receipt photo is stored for it
     * @param  list<ServiceRecordItemData>  $items  Services done
     */
    public function __construct(
        public int $id,
        public string $servicedOn,
        public int $odometerKm,
        public ?string $workshop,
        public ?float $totalCost,
        public ?string $notes,
        public string $source,
        public bool $hasReceipt,
        public array $items,
    ) {}

    /**
     * Build from a record with items.serviceType loaded.
     */
    public static function fromRecord(ServiceRecord $record): self
    {
        $items = array_values(array_map(ServiceRecordItemData::fromItem(...), $record->items->all()));
        $itemCosts = array_filter(array_map(fn (ServiceRecordItemData $i) => $i->cost, $items), fn (?float $c) => $c !== null);

        return new self(
            $record->id,
            $record->serviced_on->toDateString(),
            $record->odometer_km,
            $record->workshop,
            match (true) {
                $record->total_cost !== null => (float) $record->total_cost,
                $itemCosts !== [] => round(array_sum($itemCosts), 2),
                default => null,
            },
            $record->notes,
            $record->source->value,
            $record->receipt_path !== null,
            $items,
        );
    }
}
