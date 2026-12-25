<?php

namespace App\Modules\Profile\Models;

use App\Models\User;
use App\Modules\Profile\Enums\ActivityLevel;
use App\Modules\Profile\Enums\Goal;
use App\Modules\Profile\Enums\Sex;
use Carbon\CarbonImmutable;
use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's body stats and daily calorie/macro targets (one per user).
 *
 * @property int $id
 * @property int $user_id
 * @property int $height_cm
 * @property Sex $sex
 * @property CarbonImmutable $birth_date
 * @property ActivityLevel $activity_level
 * @property Goal $goal
 * @property string|null $goal_weight_kg decimal(5,2)
 * @property int $target_kcal
 * @property int $target_protein_g
 * @property int $target_carbs_g
 * @property int $target_fat_g
 * @property int|null $water_goal_ml Own daily water goal in ml (null: 35 ml per kg of the latest weight)
 */
#[Fillable([
    'height_cm', 'sex', 'birth_date', 'activity_level', 'goal', 'goal_weight_kg',
    'target_kcal', 'target_protein_g', 'target_carbs_g', 'target_fat_g', 'water_goal_ml',
])]
#[UseFactory(ProfileFactory::class)]
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sex' => Sex::class,
            'activity_level' => ActivityLevel::class,
            'goal' => Goal::class,
            'birth_date' => 'immutable_date:Y-m-d',
            'goal_weight_kg' => 'decimal:2',
        ];
    }

    /**
     * The user who owns this profile.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
