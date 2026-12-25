<?php

namespace App\Modules\Nutrition\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Llm\Data\LlmDraftData;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use App\Modules\Llm\Services\LlmDrafts;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Http\Requests\EstimateMealPhotoRequest;
use App\Modules\Nutrition\Http\Requests\EstimateMealTextRequest;
use App\Modules\Nutrition\Http\Requests\KeepEstimateRequest;
use App\Modules\Nutrition\Http\Requests\RefineMealRequest;
use App\Modules\Nutrition\Services\BackgroundEstimates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Starts an AI estimate of a meal from a description, a photo or a correction of its rows; the page polls the draft
 * it gets back.
 *
 * Nothing is saved as a meal here: the user reviews the draft and presses Save.
 */
class MealEstimateController extends Controller
{
    /**
     * Estimate a meal from text (202 with the draft).
     *
     * Refused: 404 without an AI provider; 422 on validation or over the hourly limit (errors.text).
     *
     * @throws ValidationException
     */
    public function text(EstimateMealTextRequest $request, LlmDrafts $drafts): JsonResponse
    {
        try {
            $draft = $drafts->start($request->user(), LlmTask::MealText, $request->string('text')->toString(), null);
        } catch (LlmRateLimited $e) {
            throw $this->limited('text', $e);
        }

        return response()->json(LlmDraftData::fromDraft($draft), 202);
    }

    /**
     * Estimate a meal from a photo, with the note the user typed if any (202 with the draft).
     *
     * Refused: 404 without an AI provider; 422 on validation or over the hourly limit (errors.photo).
     *
     * @throws ValidationException
     */
    public function photo(EstimateMealPhotoRequest $request, LlmDrafts $drafts): JsonResponse
    {
        try {
            $draft = $drafts->start($request->user(), LlmTask::MealPhoto, $request->note(), $request->file('photo'));
        } catch (LlmRateLimited $e) {
            throw $this->limited('photo', $e);
        }

        return response()->json(LlmDraftData::fromDraft($draft), 202);
    }

    /**
     * Fix the meal's current rows with a typed correction (202 with the draft). No photo is sent or stored.
     *
     * Refused: 404 without an AI provider; 422 on validation or over the hourly limit, which a fix shares with the
     * text estimate (errors.correction).
     *
     * @throws ValidationException
     */
    public function refine(RefineMealRequest $request, LlmDrafts $drafts): JsonResponse
    {
        try {
            $draft = $drafts->start($request->user(), LlmTask::RefineMeal, $request->correction(), null, [
                'foods' => $request->foods(),
            ]);
        } catch (LlmRateLimited $e) {
            throw $this->limited('correction', $e);
        }

        return response()->json(LlmDraftData::fromDraft($draft), 202);
    }

    /**
     * Keep a meal estimate going after its sheet closed: it is saved by itself to the given meal and day as soon as
     * the AI answers (at once when it already has). Redirects back, so the food page shows it running.
     *
     * Refused: 404 without a provider, when the draft is not the user's or is not a text or photo estimate; 422 on
     * the meal, day or client key.
     */
    public function background(KeepEstimateRequest $request, BackgroundEstimates $estimates, int $draft): RedirectResponse
    {
        $model = $request->user()->llmDrafts()
            ->whereIn('task', array_map(fn (LlmTask $task) => $task->value, BackgroundEstimates::TASKS))
            ->findOrFail($draft);

        $estimates->keep(
            $model,
            MealType::from($request->string('meal_type')->toString()),
            $request->string('eaten_on')->toString(),
            $request->string('client_key')->toString(),
        );

        return back();
    }

    /**
     * The 422 for a used-up hourly limit, on the field that was sent.
     */
    private function limited(string $field, LlmRateLimited $e): ValidationException
    {
        return ValidationException::withMessages([
            $field => __("You've reached the limit of AI estimates for now. Try again in :minutes min.", [
                'minutes' => $e->minutes(),
            ]),
        ]);
    }
}
