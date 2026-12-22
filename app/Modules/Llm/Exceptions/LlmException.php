<?php

namespace App\Modules\Llm\Exceptions;

use App\Modules\Llm\Enums\LlmFailure;
use RuntimeException;

/**
 * A failed LLM call. Carries only a failure code and an HTTP status: never a URL, credential, body or prompt.
 */
class LlmException extends RuntimeException
{
    /**
     * Use of() to build one.
     */
    final public function __construct(string $message, public readonly LlmFailure $failure)
    {
        parent::__construct($message);
    }

    /**
     * Build the exception for a failure, optionally with the HTTP status that caused it.
     */
    public static function of(LlmFailure $failure, ?int $status = null): self
    {
        $message = 'LLM call failed: '.$failure->value.($status !== null ? " (HTTP {$status})" : '');

        return new self($message, $failure);
    }
}
