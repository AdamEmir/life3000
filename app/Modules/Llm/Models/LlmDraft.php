<?php

namespace App\Modules\Llm\Models;

use App\Models\User;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Services\PhotoStore;
use Carbon\CarbonImmutable;
use Database\Factories\LlmDraftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An AI estimate the page polls while a queued RunLlmDraft fills it; holds user content, so it is pruned after
 * llm.draft_ttl_hours. Nothing in it is saved anywhere until the user presses Save on the editable form.
 *
 * @property int $id
 * @property int $user_id
 * @property LlmTask $task
 * @property LlmDraftStatus $status
 * @property string|null $input_text What the user typed (meal_text)
 * @property string|null $photo_path The uploaded photo on the photo disk (meal_photo, service_receipt)
 * @property array<string, mixed>|null $context Extra task input, e.g. the receipt's services and today
 * @property array<string, mixed>|null $result The estimate's toArray() once ready
 * @property LlmFailure|null $error Why it failed
 * @property CarbonImmutable $started_at When the current run was queued (reset on retry)
 * @property CarbonImmutable|null $consumed_at When a saved meal or record took over the draft (and its photo)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['task', 'status', 'input_text', 'photo_path', 'context', 'result', 'error', 'started_at', 'consumed_at'])]
#[UseFactory(LlmDraftFactory::class)]
class LlmDraft extends Model
{
    /** @use HasFactory<LlmDraftFactory> */
    use HasFactory, Prunable;

    /**
     * Write dates with their offset: started_at / consumed_at are timestamptz, and a naive UTC string would be read
     * in the database session's time zone (not always UTC). The naive created_at / updated_at ignore the offset.
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'task' => LlmTask::class,
            'status' => LlmDraftStatus::class,
            'error' => LlmFailure::class,
            'context' => 'array',
            'result' => 'array',
            'started_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
        ];
    }

    /**
     * The user who started the estimate.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Fill in the estimate, only while the draft is still pending (a late job never overwrites a timed-out or
     * cancelled draft).
     *
     * @param  array<string, mixed>  $result
     * @return bool Whether the draft was still pending and is now ready
     */
    public function markReady(array $result): bool
    {
        return $this->finish(['status' => LlmDraftStatus::Ready, 'result' => $result, 'error' => null]);
    }

    /**
     * Record why the estimate failed, only while the draft is still pending.
     *
     * @return bool Whether the draft was still pending and is now failed
     */
    public function markFailed(LlmFailure $failure): bool
    {
        return $this->finish(['status' => LlmDraftStatus::Failed, 'error' => $failure]);
    }

    /**
     * Note that a saved meal or record took over the draft, so its photo is kept; set once.
     */
    public function markConsumed(): void
    {
        if ($this->consumed_at === null) {
            $this->consumed_at = CarbonImmutable::now();
            $this->save();
        }
    }

    /**
     * True when the draft has waited for the worker longer than llm.draft_stale_after_s.
     */
    public function isStale(CarbonImmutable $now): bool
    {
        return $this->status === LlmDraftStatus::Pending
            && $this->started_at->lt($now->subSeconds((int) config('llm.draft_stale_after_s')));
    }

    /**
     * Drafts older than llm.draft_ttl_hours, removed by the daily model:prune.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', CarbonImmutable::now()->subHours((int) config('llm.draft_ttl_hours')));
    }

    /**
     * Delete the photo of a pruned draft unless a saved meal or record took it over.
     */
    protected function pruning(): void
    {
        if ($this->consumed_at === null) {
            app(PhotoStore::class)->delete($this->photo_path);
        }
    }

    /**
     * Apply the final state with a conditional update where status = pending, then mirror it on this instance.
     *
     * @param  array{status: LlmDraftStatus, error: LlmFailure|null, result?: array<string, mixed>}  $values
     */
    private function finish(array $values): bool
    {
        $row = [
            'status' => $values['status']->value,
            'error' => $values['error']?->value,
        ];

        if (array_key_exists('result', $values)) {
            $row['result'] = json_encode($values['result'], JSON_THROW_ON_ERROR);
        }

        $updated = static::query()
            ->whereKey($this->id)
            ->where('status', LlmDraftStatus::Pending->value)
            ->update($row);

        if ($updated === 0) {
            return false;
        }

        $this->forceFill($values);
        $this->syncOriginalAttributes(array_keys($values));

        return true;
    }
}
