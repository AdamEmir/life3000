<?php

namespace App\Modules\Llm\Tasks;

use App\Models\User;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Data\WeeklyInsightBody;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Services\LlmCaller;
use JsonSerializable;

/**
 * Writes the short review of one week from the summary of the user's logs (InsightContext::forWeek).
 *
 * The summary reaches the model as data; the answer is cleaned to plain text and cut to length.
 */
class GenerateWeeklyInsight
{
    public const PROMPT = InsightPrompt::SAFETY
        .' Write a short review of the week in the data. Answer JSON only, exactly this shape:'."\n"
        .InsightPrompt::WEEKLY_SHAPE."\n"
        .'headline: one sentence, under 120 characters. '
        .'observations: 2 to 4, each about one area, under 280 characters, using numbers from the data. '
        .'suggestion: one small, concrete thing to try next week, under 200 characters. '
        .'Body measurements (cm) and waist_to_height belong to the weight area; describe them only as numbers and trends, never as a diagnosis. Call waist_to_height the "waist-to-height ratio" in the text, never by its key name. '
        .'Plain text, no markdown. Write every text in ';

    public function __construct(private readonly LlmCaller $caller) {}

    /**
     * Write the insight of the week in the user's language.
     *
     * @param  JsonSerializable  $context  The week's summary (Insights' WeekSummary)
     * @param  string  $locale  en or ms
     *
     * @throws LlmException NothingFound when the answer has no headline or observation, Error when the summary cannot be
     *                      encoded, or any client failure
     */
    public function run(?User $user, JsonSerializable $context, string $locale): WeeklyInsightBody
    {
        $json = $this->caller->json($user, LlmTask::WeeklyInsight, [
            LlmMessage::system(self::PROMPT.InsightPrompt::language($locale).'.'),
            LlmMessage::user(InsightPrompt::DATA_PREFIX." for the week (JSON):\n".InsightPrompt::json($context)),
        ]);

        return WeeklyInsightBody::fromModelJson($json) ?? throw LlmException::of(LlmFailure::NothingFound);
    }
}
