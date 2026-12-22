<?php

namespace App\Modules\Reminders\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\ReminderPreferenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's saved choice for one reminder type.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type Reminder source type key
 * @property bool $enabled
 * @property string|null $local_time 'HH:MM' in the user's time zone (nudges only)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['type', 'enabled', 'local_time'])]
#[UseFactory(ReminderPreferenceFactory::class)]
class ReminderPreference extends Model
{
    /** @use HasFactory<ReminderPreferenceFactory> */
    use HasFactory;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }

    /**
     * The user the choice belongs to.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The local time as 'HH:MM' (the database returns 'HH:MM:SS').
     *
     * @return Attribute<string|null, string|null>
     */
    protected function localTime(): Attribute
    {
        return Attribute::get(fn (?string $value) => $value === null ? null : substr($value, 0, 5));
    }
}
