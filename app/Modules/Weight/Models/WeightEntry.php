<?php

namespace App\Modules\Weight\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\WeightEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One body-weight measurement per user per day.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $measured_on Local date of the measurement
 * @property string $weight_kg decimal(5,2), e.g. "72.40"
 * @property string|null $body_fat_pct decimal(4,1)
 * @property string|null $note
 */
#[Fillable(['measured_on', 'weight_kg', 'body_fat_pct', 'note'])]
#[UseFactory(WeightEntryFactory::class)]
class WeightEntry extends Model
{
    /** @use HasFactory<WeightEntryFactory> */
    use HasFactory;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'measured_on' => 'immutable_date:Y-m-d',
            'weight_kg' => 'decimal:2',
            'body_fat_pct' => 'decimal:1',
        ];
    }

    /**
     * The user who owns this entry.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
