<?php

namespace App\Modules\Vehicles\Data;

/**
 * One validated service of a submitted record.
 */
final readonly class ServiceItemInput
{
    /**
     * @param  int  $serviceTypeId  A catalogue type or the user's own
     * @param  string|null  $cost  MYR as a decimal string
     * @param  string|null  $notes  Free text
     */
    public function __construct(
        public int $serviceTypeId,
        public ?string $cost,
        public ?string $notes,
    ) {}
}
