<?php

namespace App\Modules\Llm\Data;

/**
 * One chat message, optionally with an image (a data URL).
 */
final readonly class LlmMessage
{
    /**
     * @param  string  $role  system, user or assistant
     * @param  string  $text  The message text
     * @param  string|null  $imageDataUrl  A data: URL of the image, user messages only
     */
    public function __construct(
        public string $role,
        public string $text,
        public ?string $imageDataUrl = null,
    ) {}

    /**
     * A system message.
     */
    public static function system(string $text): self
    {
        return new self('system', $text);
    }

    /**
     * A user message, with an image when given.
     */
    public static function user(string $text, ?string $imageDataUrl = null): self
    {
        return new self('user', $text, $imageDataUrl);
    }

    /**
     * An earlier answer of the model, for a chat history.
     */
    public static function assistant(string $text): self
    {
        return new self('assistant', $text);
    }

    /**
     * The message in the OpenAI chat format.
     *
     * @return array<string, mixed>
     */
    public function toOpenAi(): array
    {
        if ($this->imageDataUrl === null) {
            return ['role' => $this->role, 'content' => $this->text];
        }

        return [
            'role' => $this->role,
            'content' => [
                ['type' => 'text', 'text' => $this->text],
                ['type' => 'image_url', 'image_url' => ['url' => $this->imageDataUrl]],
            ],
        ];
    }
}
