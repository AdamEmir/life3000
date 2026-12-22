<?php

namespace App\Modules\Llm\Clients;

use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Data\LlmOptions;
use App\Modules\Llm\Data\LlmResponse;
use App\Modules\Llm\Exceptions\LlmException;

/**
 * A chat-completion provider.
 */
interface LlmClient
{
    /**
     * Send the messages and return the answer.
     *
     * @param  list<LlmMessage>  $messages
     *
     * @throws LlmException
     */
    public function chat(array $messages, LlmOptions $options): LlmResponse;
}
