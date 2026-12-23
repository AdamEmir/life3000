<?php

namespace App\Modules\Nutrition\Listeners;

use App\Modules\Llm\Events\LlmDraftReady;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Nutrition\Services\BackgroundEstimates;

/**
 * Saves a meal estimate whose sheet was closed, as soon as the AI has answered.
 */
class SaveBackgroundEstimate
{
    public function __construct(private readonly BackgroundEstimates $estimates) {}

    /**
     * Read the draft fresh (its sheet may have closed while the job ran) and save it when it was kept.
     */
    public function handle(LlmDraftReady $event): void
    {
        $draft = LlmDraft::query()->find($event->draftId);

        if ($draft !== null) {
            $this->estimates->saveIfReady($draft);
        }
    }
}
