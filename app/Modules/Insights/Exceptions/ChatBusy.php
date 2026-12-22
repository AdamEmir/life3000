<?php

namespace App\Modules\Insights\Exceptions;

use RuntimeException;

/**
 * The user already has an answer pending; nothing was stored or queued.
 */
class ChatBusy extends RuntimeException
{
    /**
     * A refused send or retry while another answer is pending.
     */
    public function __construct()
    {
        parent::__construct('A chat answer is already pending.');
    }
}
