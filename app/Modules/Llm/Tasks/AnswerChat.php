<?php

namespace App\Modules\Llm\Tasks;

use App\Models\User;
use App\Modules\Llm\Data\ChatAnswer;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Services\LlmCaller;
use InvalidArgumentException;
use JsonSerializable;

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
     * @param  JsonSerializable  $context  The summary of the user's logs (Insights' ChatSummary)
     * @param  list<LlmMessage>  $history  User and assistant messages, oldest first, ending with the question
     * @param  string  $locale  en or ms
     *
     * @throws InvalidArgumentException When the history is empty or does not end with a user message (no call is made)
     * @throws LlmException NothingFound when the answer has no text, Error when the summary cannot be encoded, or any
     *                      client failure
     */
    public function run(?User $user, JsonSerializable $context, array $history, string $locale): ChatAnswer
    {
        $last = end($history);

        if ($last === false || $last->role !== 'user') {
            throw new InvalidArgumentException('The chat history must end with a user message.');
        }

        $json = $this->caller->json($user, LlmTask::Chat, [
            LlmMessage::system(self::PROMPT.InsightPrompt::language($locale).'.'),
            LlmMessage::user(InsightPrompt::DATA_PREFIX." (JSON):\n".InsightPrompt::json($context)),
            ...$history,
        ]);

        return ChatAnswer::fromModelJson($json) ?? throw LlmException::of(LlmFailure::NothingFound);
    }
}
