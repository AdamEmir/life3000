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
 * @property string|null $sugar_g decimal(5,1) total sugar in grams; null when not known
 * @property string|null $added_sugar_g decimal(5,1) added sugar in grams; null when not known
 * @property string|null $fibre_g decimal(5,1) fibre in grams; null when not known
 * @property int|null $sodium_mg sodium in milligrams; null when not known
 * @property string|null $ai_confidence decimal(3,2) from 0 to 1, set by the LLM (M5)
 * @property array<string, mixed>|null $ai_reasoning AI notes: portion, serving grams, one line per number, scale
 */
#[Fillable(['name', 'quantity', 'unit', 'kcal', 'protein_g', 'carbs_g', 'fat_g', 'sugar_g', 'added_sugar_g', 'fibre_g', 'sodium_mg', 'ai_confidence', 'ai_reasoning'])]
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
            'sugar_g' => 'decimal:1',
            'added_sugar_g' => 'decimal:1',
            'fibre_g' => 'decimal:1',
            'sodium_mg' => 'integer',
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
