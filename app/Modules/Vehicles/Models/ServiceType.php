<?php

namespace App\Modules\Vehicles\Models;

use App\Models\User;
use Database\Factories\ServiceTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A kind of service: a catalogue entry (user_id null, seeded by its migration) or a user's own.
 *
 * Catalogue names are English translation keys; custom names are shown as typed.
 *
 * @property int $id
 * @property int|null $user_id Null for the catalogue
 * @property string|null $key Catalogue slug, e.g. engine_oil
 * @property string $name
 * @property int|null $default_interval_km
 * @property int|null $default_interval_months
 * @property bool $tracked_by_default New cars get a schedule for it
 */
#[Fillable(['name', 'default_interval_km', 'default_interval_months'])]
#[UseFactory(ServiceTypeFactory::class)]
class ServiceType extends Model
{
    /** @use HasFactory<ServiceTypeFactory> */
    use HasFactory;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_interval_km' => 'integer',
            'default_interval_months' => 'integer',
            'tracked_by_default' => 'boolean',
        ];
    }

    /**
     * The owner of a custom type (null for the catalogue).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Only the shared catalogue.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function catalogue(Builder $query): void
    {
        $query->whereNull('user_id');
    }

    /**
     * The catalogue plus the given user's own types: everything that user may pick.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('user_id')->orWhere('user_id', $user->id));
    }

    /**
     * Whether this is a user's own type rather than a catalogue entry.
     */
    public function isCustom(): bool
    {
        return $this->user_id !== null;
    }

    /**
     * The name in the current language: catalogue names are translated, custom names are shown as typed.
     */
    public function displayName(): string
    {
        return $this->isCustom() ? $this->name : __($this->name);
    }
}
