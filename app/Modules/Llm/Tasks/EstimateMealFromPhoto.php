<?php

namespace App\Modules\Llm\Tasks;

use App\Models\User;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Data\MealEstimate;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Services\LlmCaller;
use App\Modules\Llm\Services\PhotoStore;

/**
 * Estimates the nutrition of a meal from a photo.
 */
class EstimateMealFromPhoto
{
    public const PROMPT = <<<'TXT'
You estimate the nutrition of food eaten in Malaysia. Identify each food and drink in the photo. Answer with JSON only, exactly this shape:
{"foods":[{"name":string,"quantity":number,"unit":string|null,"kcal":integer,"protein_g":number,"carbs_g":number,"fat_g":number,"confidence":number}]}
kcal, protein_g, carbs_g and fat_g are totals for the quantity eaten. confidence is between 0 and 1. If there is no food, answer {"foods":[]}.
TXT;

    public function __construct(private readonly LlmCaller $caller, private readonly PhotoStore $photos) {}

    /**
     * Estimate the foods in a stored photo.
     *
     * @throws LlmException NothingFound when no food was found, or any client failure
     */
    public function run(?User $user, string $photoPath): MealEstimate
    {
        return $this->runWithDataUrl($user, $this->photos->dataUrl($photoPath));
    }

    /**
     * Estimate the foods in an image given as a data: URL (the smoke command reads local files).
     *
     * @throws LlmException
     */
    public function runWithDataUrl(?User $user, string $dataUrl): MealEstimate
    {
        $json = $this->caller->json($user, LlmTask::MealPhoto, [
            LlmMessage::system(self::PROMPT),
            LlmMessage::user('Estimate this meal.', $dataUrl),
        ]);

        $estimate = MealEstimate::fromModelJson($json);

        return $estimate->foods === [] ? throw LlmException::of(LlmFailure::NothingFound) : $estimate;
    }
}
