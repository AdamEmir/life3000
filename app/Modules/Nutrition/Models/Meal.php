<?php

namespace App\Modules\Nutrition\Models;

use App\Models\User;
use App\Modules\Llm\Services\PhotoStore;
use App\Modules\Nutrition\Enums\MealSource;
use App\Modules\Nutrition\Enums\MealType;
use Carbon\CarbonImmutable;
use Database\Factories\MealFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One Save of foods eaten on a day, of one meal type.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $eaten_on Local date of the meal
 * @property MealType $meal_type
 * @property MealSource $source
 * @property string|null $photo_path Private-disk path of the meal photo (M5)
 * @property string|null $notes
 * @property string $client_key Per-Save UUID that makes a retried Save idempotent
 * @property-read Collection<int, MealItem> $items
 */
#[Fillable(['eaten_on', 'meal_type', 'source', 'photo_path', 'notes', 'client_key'])]
#[UseFactory(MealFactory::class)]
class Meal extends Model
{
    /** @use HasFactory<MealFactory> */
    use HasFactory;

    /**
     * Delete the photo together with the meal.
     */
    protected static function booted(): void
    {
        static::deleted(fn (Meal $meal) => app(PhotoStore::class)->delete($meal->photo_path));
    }

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'eaten_on' => 'immutable_date:Y-m-d',
            'meal_type' => MealType::class,
            'source' => MealSource::class,
        ];
    }

    /**
     * The user who ate the meal.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The foods in this meal, in the order they were added.
     *
     * @return HasMany<MealItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MealItem::class)->orderBy('id');
    }
}
