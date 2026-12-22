<?php

namespace App\Modules\Insights\Models;

use App\Models\User;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Llm\Enums\LlmFailure;
use Carbon\CarbonImmutable;
use Database\Factories\InsightFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The AI review of one of the user's local weeks (Monday to Sunday). Claimed once per user and week by
 * WeeklyInsights::claim(), filled by GenerateWeeklyInsightJob, pruned after insights.keep_weeks weeks.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $period_start The Monday the week starts on
 * @property CarbonImmutable $period_end The Sunday it ends on
 * @property GenerationStatus $status
 * @property array<string, mixed>|null $body The insight once ready: WeeklyInsightBody::toArray()
 * @property string $locale The language it is written in (en or ms), set when queued
 * @property string|null $model The model name requested for it
 * @property LlmFailure|null $error Why it failed
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at When it was queued, retried or finished
 */
#[Fillable(['period_start', 'period_end', 'status', 'body', 'locale', 'model', 'error'])]
#[UseFactory(InsightFactory::class)]
class Insight extends Model
{
    /** @use HasFactory<InsightFactory> */
    use HasFactory, Prunable;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'status' => GenerationStatus::class,
            'error' => LlmFailure::class,
            'body' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * The user the insight is about.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Store the written insight, only while it is still pending (a late job never overwrites a timed-out row).
     *
     * @param  array<string, mixed>  $body  WeeklyInsightBody::toArray()
     * @param  string  $model  The model name requested
     * @return bool Whether the insight was still pending and is now ready
     */
    public function markReady(array $body, string $model): bool
    {
        return $this->finish(['status' => GenerationStatus::Ready, 'body' => $body, 'model' => $model, 'error' => null]);
    }

    /**
     * Record why the insight failed, only while it is still pending.
     *
     * @return bool Whether the insight was still pending and is now failed
     */
    public function markFailed(LlmFailure $failure): bool
    {
        return $this->finish(['status' => GenerationStatus::Failed, 'error' => $failure]);
    }

    /**
     * True when the insight has been pending longer than insights.insight_stale_after_s (the worker never got to it).
     */
    public function isStale(CarbonImmutable $now): bool
    {
        return $this->status === GenerationStatus::Pending
            && $this->updated_at !== null
            && $this->updated_at->lt($now->subSeconds((int) config('insights.insight_stale_after_s')));
    }

    /**
     * Finished insights older than insights.keep_weeks weeks, removed by the daily model:prune. A pending row is never
     * pruned, so its job always finds it.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->where('created_at', '<', CarbonImmutable::now()->subWeeks((int) config('insights.keep_weeks')))
            ->where('status', '!=', GenerationStatus::Pending->value);
    }

    /**
     * Apply the final state with a conditional update where status = pending, then mirror it on this instance.
     *
     * @param  array{status: GenerationStatus, error: LlmFailure|null, body?: array<string, mixed>, model?: string}  $values
     */
    private function finish(array $values): bool
    {
        $values['updated_at'] = $this->freshTimestamp();

        $row = [
            'status' => $values['status']->value,
            'error' => $values['error']?->value,
            'updated_at' => $values['updated_at'],
        ];

        if (array_key_exists('body', $values)) {
            $row['body'] = json_encode($values['body'], JSON_THROW_ON_ERROR);
        }

        if (array_key_exists('model', $values)) {
            $row['model'] = $values['model'];
        }

        $updated = static::query()
            ->whereKey($this->id)
            ->where('status', GenerationStatus::Pending->value)
            ->update($row);

        if ($updated === 0) {
            return false;
        }

        $this->forceFill($values);
        $this->syncOriginalAttributes(array_keys($values));

        return true;
    }
}
