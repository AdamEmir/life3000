<?php

namespace App\Modules\Llm\Tasks;

use App\Models\User;
use App\Modules\Llm\Data\ChatAnswer;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Services\LlmCaller;

/**
 * Answers the user's chat question from the summary of their logs (InsightContext::forChat) and the chat so far.
 *
 * The summary reaches the model as data; the answer is cleaned to plain text and cut to length.
 */
class AnswerChat
{
    public const PROMPT = InsightPrompt::SAFETY
        ." Answer the user's last question. Answer JSON only, exactly {\"answer\": string}. "
        .'In the answer use plain text: short paragraphs, and lines starting with "- " for lists; '
        .'no other markdown, no tables. Keep it under 250 words. Write in ';

    public function __construct(private readonly LlmCaller $caller) {}

    /**
     * Answer the last question of the history in the user's language.
     *
     * @param  array<string, mixed>  $context  The summary of the user's logs
     * @param  list<LlmMessage>  $history  User and assistant messages, oldest first, ending with the question
     * @param  string  $locale  en or ms
     *
     * @throws LlmException NothingFound when the answer has no text, or any client failure
     */
    public function run(?User $user, array $context, array $history, string $locale): ChatAnswer
    {
        $json = $this->caller->json($user, LlmTask::Chat, [
            LlmMessage::system(self::PROMPT.InsightPrompt::language($locale).'.'),
            LlmMessage::user("Data from my logs (JSON):\n"
                .json_encode($context, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)),
            ...$history,
        ]);

        return ChatAnswer::fromModelJson($json) ?? throw LlmException::of(LlmFailure::NothingFound);
    }
}
