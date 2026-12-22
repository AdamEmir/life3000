<?php

namespace App\Modules\Vehicles\Data;

/**
 * A validated service record as submitted, passed from the request to ServiceRecordWriter.
 */
final readonly class ServiceRecordInput
{
    /**
     * @param  string  $servicedOn  Y-m-d
     * @param  int  $odometerKm  Odometer at the visit
     * @param  string|null  $workshop  Where it was done
     * @param  string|null  $totalCost  MYR as a decimal string, e.g. "1250.50"
     * @param  string|null  $notes  Free text
     * @param  list<ServiceItemInput>  $items  Services done, at least one
     */
    public function __construct(
        public string $servicedOn,
        public int $odometerKm,
        public ?string $workshop,
        public ?string $totalCost,
        public ?string $notes,
        public array $items,
    ) {}
}
