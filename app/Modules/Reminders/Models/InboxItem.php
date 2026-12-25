<?php

namespace App\Modules\Reminders\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A bell item: a row of the notifications table, one event reminder. Pruned after reminders.inbox_ttl_days.
 */
class InboxItem extends DatabaseNotification
{
    use Prunable;

    /**
     * Items older than reminders.inbox_ttl_days, removed by the daily model:prune.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', CarbonImmutable::now()->subDays((int) config('reminders.inbox_ttl_days')));
    }
}
