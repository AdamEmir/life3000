<?php

namespace App\Modules\Nutrition\Models;

use App\Models\User;
use Database\Factories\SavedFoodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reusable food of the user, with kcal and macros for one serving.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $serving_quantity decimal(8,2), e.g. "1.00"
 * @property string|null $serving_unit
 * @property int $kcal
 * @property string $protein_g decimal(5,1) in grams
 * @property string $carbs_g decimal(5,1) in grams
 * @property string $fat_g decimal(5,1) in grams
 */
#[Fillable(['name', 'serving_quantity', 'serving_unit', 'kcal', 'protein_g', 'carbs_g', 'fat_g'])]
#[UseFactory(SavedFoodFactory::class)]
class SavedFood extends Model
{
    /** @use HasFactory<SavedFoodFactory> */
    use HasFactory;

    /** Laravel would singularise the last word of "saved_foods" wrongly, so name the table. */
    protected $table = 'saved_foods';

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'serving_quantity' => 'decimal:2',
            'kcal' => 'integer',
            'protein_g' => 'decimal:1',
            'carbs_g' => 'decimal:1',
            'fat_g' => 'decimal:1',
        ];
    }

    /**
     * The owner.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
