<?php

namespace App\Modules\Insights\Enums;

/**
 * Where a weekly insight or a chat answer is: queued for the model, written, or failed (see its error).
 */
enum GenerationStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
}
