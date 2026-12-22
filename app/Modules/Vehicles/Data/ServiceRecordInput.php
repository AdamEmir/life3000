<?php

namespace App\Modules\Vehicles\Data;

use App\Modules\Vehicles\Enums\ServiceRecordSource;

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
     * @param  ServiceRecordSource  $source  Manual, or receipt_ai when it comes from a scanned receipt (new records only)
     * @param  string|null  $receiptPath  The AI draft's receipt photo; the new record takes it only when it wins the claim on the draft
     * @param  int|null  $draftId  The AI draft this record came from; ServiceRecordWriter claims it atomically (new records only)
     */
    public function __construct(
        public string $servicedOn,
        public int $odometerKm,
        public ?string $workshop,
        public ?string $totalCost,
        public ?string $notes,
        public array $items,
        public ServiceRecordSource $source = ServiceRecordSource::Manual,
        public ?string $receiptPath = null,
        public ?int $draftId = null,
    ) {}
}
