<?php

namespace App\Modules\Nutrition\Models;

use Database\Factories\MealItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One food in a meal; kcal and macros are totals for the quantity eaten.
 *
 * @property int $id
 * @property int $meal_id
 * @property string $name
 * @property string $quantity decimal(8,2), e.g. "1.50"
 * @property string|null $unit
 * @property int $kcal
 * @property string $protein_g decimal(5,1) in grams
 * @property string $carbs_g decimal(5,1) in grams
 * @property string $fat_g decimal(5,1) in grams
 * @property string|null $ai_confidence decimal(3,2) from 0 to 1, set by the LLM (M5)
 * @property array<string, mixed>|null $ai_reasoning AI notes: portion, one line per number, scale
 */
#[Fillable(['name', 'quantity', 'unit', 'kcal', 'protein_g', 'carbs_g', 'fat_g', 'ai_confidence', 'ai_reasoning'])]
#[UseFactory(MealItemFactory::class)]
class MealItem extends Model
{
    /** @use HasFactory<MealItemFactory> */
    use HasFactory;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'kcal' => 'integer',
            'protein_g' => 'decimal:1',
            'carbs_g' => 'decimal:1',
            'fat_g' => 'decimal:1',
            'ai_confidence' => 'decimal:2',
            'ai_reasoning' => 'array',
        ];
    }

    /**
     * The meal this food belongs to.
     *
     * @return BelongsTo<Meal, $this>
     */
    public function meal(): BelongsTo
    {
        return $this->belongsTo(Meal::class);
    }
}
