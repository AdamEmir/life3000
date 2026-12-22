<?php

namespace App\Modules\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Llm\Data\LlmDraftData;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use App\Modules\Llm\Services\LlmDrafts;
use App\Modules\Vehicles\Http\Requests\ScanReceiptRequest;
use App\Modules\Vehicles\Models\ServiceType;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Starts an AI read of a service receipt photo; the page polls the draft it gets back.
 *
 * Nothing is saved as a service record here: the user reviews the draft and presses Save.
 */
class ReceiptScanController extends Controller
{
    /**
     * Read a receipt photo (202 with the draft).
     *
     * Refused: 404 without an AI provider or when the car is not the user's; 422 on validation or over the hourly
     * limit (errors.photo).
     *
     * @throws ValidationException
     */
    public function store(ScanReceiptRequest $request, LlmDrafts $drafts): JsonResponse
    {
        $user = $request->user();

        try {
            $draft = $drafts->start($user, LlmTask::ServiceReceipt, null, $request->file('photo'), [
                'services' => ServiceType::catalogue()->orderBy('id')->pluck('name', 'key')->all(),
                'today' => $user->today()->toDateString(),
            ]);
        } catch (LlmRateLimited $e) {
            throw ValidationException::withMessages([
                'photo' => __("You've reached the limit of AI estimates for now. Try again in :minutes min.", [
                    'minutes' => $e->minutes(),
                ]),
            ]);
        }

        return response()->json(LlmDraftData::fromDraft($draft), 202);
    }
}
