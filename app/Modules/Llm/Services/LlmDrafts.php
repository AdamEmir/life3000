<?php

namespace App\Modules\Llm\Services;

use App\Models\User;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use App\Modules\Llm\Jobs\RunLlmDraft;
use App\Modules\Llm\Models\LlmDraft;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Starts, retries, cancels and times out AI estimate drafts; the queued RunLlmDraft does the model call.
 */
class LlmDrafts
{
    public function __construct(private readonly PhotoStore $photos) {}

    /**
     * Whether an AI provider is configured; without one the AI features are hidden and their endpoints 404.
     */
    public function available(): bool
    {
        return config('llm.driver') !== null;
    }

    /**
     * Queue a new estimate, replacing the user's pending draft of the same task.
     *
     * @param  array<string, mixed>  $context  Extra task input (service_receipt: services, today; refine_meal: foods)
     *
     * @throws LlmRateLimited When the task's hourly limit is used up (nothing is stored)
     */
    public function start(User $user, LlmTask $task, ?string $text, ?UploadedFile $photo, array $context = []): LlmDraft
    {
        $this->hit($user, $task);

        $user->llmDrafts()
            ->where('task', $task->value)
            ->where('status', LlmDraftStatus::Pending->value)
            ->get()
            ->each(fn (LlmDraft $pending) => $this->cancel($pending));

        $folder = $task->photoFolder();
        $photoPath = $photo !== null && $folder !== null ? $this->photos->store($user->id, $photo, $folder) : null;

        $draft = $user->llmDrafts()->create([
            'task' => $task,
            'status' => LlmDraftStatus::Pending,
            'input_text' => $text,
            'photo_path' => $photoPath,
            'context' => $context === [] ? null : $context,
            'started_at' => CarbonImmutable::now(),
        ]);

        return $this->dispatch($draft);
    }

    /**
     * Run a failed draft again; any other draft is returned unchanged and nothing is queued.
     *
     * @throws LlmRateLimited When the task's hourly limit is used up (the draft stays failed)
     */
    public function retry(LlmDraft $draft): LlmDraft
    {
        if ($draft->status !== LlmDraftStatus::Failed) {
            return $draft;
        }

        $this->hit($draft->user, $draft->task);

        $draft->update([
            'status' => LlmDraftStatus::Pending,
            'error' => null,
            'started_at' => CarbonImmutable::now(),
        ]);

        return $this->dispatch($draft);
    }

    /**
     * Delete the draft, and its photo unless a saved meal or record took it over.
     */
    public function cancel(LlmDraft $draft): void
    {
        if ($draft->consumed_at === null) {
            $this->photos->delete($draft->photo_path);
        }

        $draft->delete();
    }

    /**
     * Report a draft that waited for the worker too long as failed (timeout).
     */
    public function refresh(LlmDraft $draft, CarbonImmutable $now): LlmDraft
    {
        if ($draft->isStale($now)) {
            $draft->markFailed(LlmFailure::Timeout);
        }

        return $draft;
    }

    /**
     * Count one call against the user's hourly limit for the task (a fix shares the meal text limit).
     *
     * @throws LlmRateLimited
     */
    private function hit(User $user, LlmTask $task): void
    {
        $key = "llm:{$task->settingsKey()}:{$user->id}";

        if (! RateLimiter::attempt($key, $task->hourlyLimit(), fn (): bool => true, 3600)) {
            throw new LlmRateLimited(RateLimiter::availableIn($key));
        }
    }

    /**
     * Queue the run and return the draft as it now is (the sync queue has already run it).
     */
    private function dispatch(LlmDraft $draft): LlmDraft
    {
        RunLlmDraft::dispatch($draft->id);

        return $draft->refresh();
    }
}
