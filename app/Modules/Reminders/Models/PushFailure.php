<?php

namespace App\Modules\Reminders\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * One failed web push, for the admin health page. Holds the push service host, the HTTP status and a scrubbed
 * reason; never the endpoint path or keys. Pruned after 30 days.
 *
 * @property int $id
 * @property string|null $host
 * @property int|null $status
 * @property bool $expired Whether the push service said the subscription is gone
 * @property string $reason
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['host', 'status', 'expired', 'reason'])]
class PushFailure extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expired' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /**
     * Rows older than 30 days, removed by the daily model:prune.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', CarbonImmutable::now()->subDays(30));
    }
}
