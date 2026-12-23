<?php

namespace App\Modules\Llm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Llm\Data\LlmDraftData;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Services\LlmDrafts;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * The small JSON endpoints the page polls while an AI estimate runs: show, cancel and retry a draft.
 *
 * Every action answers 404 when no AI provider is configured or the draft is not the user's.
 */
class LlmDraftController extends Controller
{
    /**
     * The draft's current state; a draft stuck pending past llm.draft_stale_after_s is reported failed (timeout).
     *
     * Refused: 404 without a provider or when it is not the user's.
     */
    public function show(Request $request, LlmDrafts $drafts, int $draft): JsonResponse
    {
        $model = $drafts->refresh($this->draft($request, $drafts, $draft), CarbonImmutable::now());

        return response()->json(LlmDraftData::fromDraft($model));
    }

    /**
     * Cancel the draft: delete it, and its photo unless a saved meal or record took it over.
     *
     * Refused: 404 without a provider or when it is not the user's.
     */
    public function destroy(Request $request, LlmDrafts $drafts, int $draft): Response
    {
        $drafts->cancel($this->draft($request, $drafts, $draft));

        return response()->noContent();
    }

    /**
     * Queue a failed draft again (202); any other draft comes back unchanged (202, nothing queued).
     *
     * Refused: 404 without a provider or when it is not the user's; 422 (errors.retry) over the hourly limit.
     *
     * @throws ValidationException
     */
    public function retry(Request $request, LlmDrafts $drafts, int $draft): JsonResponse
    {
        $model = $this->draft($request, $drafts, $draft);

        try {
            $model = $drafts->retry($model);
        } catch (LlmRateLimited $e) {
            throw ValidationException::withMessages([
                'retry' => __("You've reached the limit of AI estimates for now. Try again in :minutes min.", [
                    'minutes' => $e->minutes(),
                ]),
            ]);
        }

        return response()->json(LlmDraftData::fromDraft($model), 202);
    }

    /**
     * The user's draft by id; 404 without a provider or when it is not theirs.
     */
    private function draft(Request $request, LlmDrafts $drafts, int $id): LlmDraft
    {
        abort_unless($drafts->available(), 404);

        return $request->user()->llmDrafts()->findOrFail($id);
    }
}
