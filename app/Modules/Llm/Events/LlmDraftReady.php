<?php

namespace App\Modules\Llm\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An AI draft has just finished with a result (pending to ready). Carries only the id: a listener reads the draft.
 */
final class LlmDraftReady
{
    use Dispatchable;

    /**
     * @param  int  $draftId  The draft that is now ready
     */
    public function __construct(public readonly int $draftId) {}
}
