<?php

namespace App\Modules\Vehicles\Enums;

/**
 * Where a service record came from: typed in, or read from a receipt photo by the LLM (M5).
 */
enum ServiceRecordSource: string
{
    case Manual = 'manual';
    case ReceiptAi = 'receipt_ai';
}
