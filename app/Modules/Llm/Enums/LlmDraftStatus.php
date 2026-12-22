<?php

namespace App\Modules\Llm\Enums;

/**
 * Where an AI estimate draft stands: waiting for the worker, filled in, or failed.
 */
enum LlmDraftStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
}
