<?php

namespace App\Modules\Insights\Models;

use App\Models\User;
use App\Modules\Insights\Enums\ChatRole;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Llm\Enums\LlmFailure;
use Carbon\CarbonImmutable;
use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message of the user's chat over their own logs: a question of the user (always ready) or the model's answer
 * (pending until AnswerChatJob fills it). At most one pending answer per user (chat_messages_one_pending).
 *
 * @property int $id
 * @property int $user_id
 * @property ChatRole $role
 * @property string|null $content The text, cleaned; null while an answer is pending or after it failed
 * @property GenerationStatus $status
 * @property LlmFailure|null $error Why the answer failed
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at When it was sent, retried or finished
 */
#[Fillable(['role', 'content', 'status', 'error'])]
#[UseFactory(ChatMessageFactory::class)]
class ChatMessage extends Model
{
    /** @use HasFactory<ChatMessageFactory> */
    use HasFactory;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => ChatRole::class,
            'status' => GenerationStatus::class,
            'error' => LlmFailure::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * The user whose chat this is.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Store the answer, only while it is still pending (a late job never overwrites a cancelled or timed-out row).
     *
     * @param  string  $content  The cleaned answer text
     * @return bool Whether the answer was still pending and is now ready
     */
    public function markReady(string $content): bool
    {
        return $this->finish(['status' => GenerationStatus::Ready, 'content' => $content, 'error' => null]);
    }

    /**
     * Record why the answer failed, only while it is still pending.
     *
     * @return bool Whether the answer was still pending and is now failed
     */
    public function markFailed(LlmFailure $failure): bool
    {
        return $this->finish(['status' => GenerationStatus::Failed, 'error' => $failure]);
    }

    /**
     * True when the answer has been pending longer than insights.chat_stale_after_s (the worker never got to it).
     */
    public function isStale(CarbonImmutable $now): bool
    {
        return $this->status === GenerationStatus::Pending
            && $this->updated_at !== null
            && $this->updated_at->lt($now->subSeconds((int) config('insights.chat_stale_after_s')));
    }

    /**
     * Apply the final state with a conditional update where status = pending, then mirror it on this instance.
     *
     * @param  array{status: GenerationStatus, error: LlmFailure|null, content?: string}  $values
     */
    private function finish(array $values): bool
    {
        $values['updated_at'] = $this->freshTimestamp();

        $row = [
            'status' => $values['status']->value,
            'error' => $values['error']?->value,
            'updated_at' => $values['updated_at'],
        ];

        if (array_key_exists('content', $values)) {
            $row['content'] = $values['content'];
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
