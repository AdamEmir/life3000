<?php

namespace App\Modules\Water\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\WaterLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One glass of water drunk on a day.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $drunk_on Local date of the glass
 * @property int $ml
 * @property string $client_key Per-tap UUID that makes a retried tap idempotent and names the glass for Undo
 */
#[Fillable(['drunk_on', 'ml', 'client_key'])]
#[UseFactory(WaterLogFactory::class)]
class WaterLog extends Model
{
    /** @use HasFactory<WaterLogFactory> */
    use HasFactory;

    /** Millilitres in one glass. */
    public const int GLASS_ML = 250;

    /** Most glasses that can be logged on one day. */
    public const int MAX_PER_DAY = 40;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'drunk_on' => 'immutable_date:Y-m-d',
            'ml' => 'integer',
        ];
    }

    /**
     * The user who owns this glass.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
