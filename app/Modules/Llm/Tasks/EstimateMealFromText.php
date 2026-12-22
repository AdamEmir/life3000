<?php

namespace App\Modules\Llm\Tasks;

use App\Models\User;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Data\MealEstimate;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Services\LlmCaller;

/**
 * Estimates the nutrition of a meal the user described in words.
 */
class EstimateMealFromText
{
    public const PROMPT = <<<'TXT'
You estimate the nutrition of food eaten in Malaysia. Answer with JSON only, exactly this shape:
{"foods":[{"name":string,"quantity":number,"unit":string|null,"kcal":integer,"protein_g":number,"carbs_g":number,"fat_g":number,"confidence":number}]}
kcal, protein_g, carbs_g and fat_g are totals for the quantity eaten. confidence is between 0 and 1. Keep the food names the user wrote. If there is no food, answer {"foods":[]}.
TXT;

    public function __construct(private readonly LlmCaller $caller) {}

    /**
     * Estimate the foods in the text.
     *
     * @throws LlmException NothingFound when no food was found, or any client failure
     */
    public function run(?User $user, string $text): MealEstimate
    {
        $json = $this->caller->json($user, LlmTask::MealText, [
            LlmMessage::system(self::PROMPT),
            LlmMessage::user($text),
        ]);

        $estimate = MealEstimate::fromModelJson($json);

        return $estimate->foods === [] ? throw LlmException::of(LlmFailure::NothingFound) : $estimate;
    }
}
