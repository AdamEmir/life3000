<?php

namespace App\Modules\Llm\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\LlmRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One LLM call in the cost log (no prompt, image or answer is stored).
 *
 * @property int $id
 * @property int|null $user_id Null for the smoke command
 * @property string $task An LlmTask value
 * @property string $model
 * @property int|null $tokens_in
 * @property int|null $tokens_out
 * @property int $ms Duration of the call in milliseconds
 * @property string $status "ok" or an LlmFailure value
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['user_id', 'task', 'model', 'tokens_in', 'tokens_out', 'ms', 'status'])]
#[UseFactory(LlmRequestFactory::class)]
class LlmRequest extends Model
{
    /** @use HasFactory<LlmRequestFactory> */
    use HasFactory, Prunable;

    public const UPDATED_AT = null;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /**
     * Calls older than 90 days are dropped (model:prune).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', CarbonImmutable::now()->subDays(90));
    }

    /**
     * The user who made the call.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
