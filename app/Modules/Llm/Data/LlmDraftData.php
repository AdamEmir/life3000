<?php

namespace App\Modules\Llm\Data;

use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Models\LlmDraft;

/**
 * The polled state of an AI estimate draft, as JSON for the page.
 */
final readonly class LlmDraftData
{
    /**
     * @param  string  $task  An LlmTask value
     * @param  string  $status  An LlmDraftStatus value
     * @param  string|null  $error  An LlmFailure value when failed
     * @param  string|null  $message  The translated failure sentence when failed
     * @param  array<string, mixed>|null  $result  The estimate (MealEstimate / ReceiptEstimate toArray()) when ready
     */
    public function __construct(
        public int $id,
        public string $task,
        public string $status,
        public ?string $error,
        public ?string $message,
        public ?array $result,
    ) {}

    /**
     * Build from a draft.
     */
    public static function fromDraft(LlmDraft $draft): self
    {
        $failed = $draft->status === LlmDraftStatus::Failed;

        return new self(
            $draft->id,
            $draft->task->value,
            $draft->status->value,
            $draft->error?->value,
            $failed ? ($draft->error ?? LlmFailure::Error)->message($draft->task) : null,
            $draft->result,
        );
    }
}
