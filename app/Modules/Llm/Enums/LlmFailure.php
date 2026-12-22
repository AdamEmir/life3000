<?php

namespace App\Modules\Llm\Enums;

/**
 * Why an LLM call produced nothing usable; stored in llm_requests.status and shown to the user via message().
 */
enum LlmFailure: string
{
    case Timeout = 'timeout';
    case Unauthorized = 'unauthorized';
    case Unavailable = 'unavailable';
    case EmptyContent = 'empty_content';
    case InvalidJson = 'invalid_json';
    case NothingFound = 'nothing_found';
    case Error = 'error';

    /**
     * The translated sentence the user sees for this failure of the task.
     */
    public function message(LlmTask $task): string
    {
        return match ($this) {
            self::Timeout => __('The estimate took too long. Try again.'),
            self::InvalidJson => __("The AI gave an answer we couldn't read. Try again."),
            self::NothingFound => match ($task) {
                LlmTask::MealText => __('No food found in that. Try describing it differently.'),
                LlmTask::MealPhoto => __('No food found in this photo. Try another one.'),
                LlmTask::ServiceReceipt => __('No service found on this receipt. Try a clearer photo.'),
                LlmTask::RefineMeal => __('No food left after that fix. Try describing the change differently.'),
                LlmTask::WeeklyInsight, LlmTask::Chat => __("The AI gave an answer we couldn't read. Try again."),
            },
            default => __("The AI service isn't available right now. Try again later, or enter it yourself."),
        };
    }
}
