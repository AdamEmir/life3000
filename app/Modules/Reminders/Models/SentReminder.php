<?php

namespace App\Modules\Reminders\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\SentReminderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A claimed reminder (the send-once log): one row per user, type, subject and due key. Written only through
 * ReminderLog::claim(); pruned after reminders.log_ttl_days.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type Reminder source type key
 * @property string $subject Stable id of the thing reminded about
 * @property string $due_key Which due state was reminded of
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['type', 'subject', 'due_key'])]
#[UseFactory(SentReminderFactory::class)]
class SentReminder extends Model
{
    /** @use HasFactory<SentReminderFactory> */
    use HasFactory, Prunable;

    public const UPDATED_AT = null;

    /**
     * The user who was reminded.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Rows older than reminders.log_ttl_days, removed by the daily model:prune.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', CarbonImmutable::now()->subDays((int) config('reminders.log_ttl_days')));
    }
}
