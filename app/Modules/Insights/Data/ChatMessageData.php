<?php

namespace App\Modules\Insights\Data;

use App\Modules\Insights\Models\ChatMessage;

/**
 * A chat message as sent to the Insights page. The text is shown as text only.
 */
final readonly class ChatMessageData
{
    /**
     * @param  string  $role  user or assistant
     * @param  string|null  $content  null while an answer is pending or after it failed
     * @param  string  $status  pending, ready or failed
     */
    public function __construct(
        public int $id,
        public string $role,
        public ?string $content,
        public string $status,
    ) {}

    /**
     * Build from a chat message.
     */
    public static function fromMessage(ChatMessage $message): self
    {
        return new self($message->id, $message->role->value, $message->content, $message->status->value);
    }
}
