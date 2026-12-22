<?php

namespace App\Modules\Llm\Data;

/**
 * One catalogue service read off a receipt.
 */
final readonly class ReceiptItemEstimate
{
    /**
     * @param  string  $serviceKey  A service_types.key
     * @param  float|null  $cost  0–100,000 MYR, null when unreadable or out of range
     */
    public function __construct(public string $serviceKey, public ?float $cost) {}
}
