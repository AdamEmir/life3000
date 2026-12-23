<?php

namespace App\Modules\Nutrition\Data;

use App\Modules\Nutrition\Enums\MealSource;
use App\Modules\Nutrition\Enums\MealType;

/**
 * A validated meal as submitted, passed to MealWriter.
 */
final readonly class MealInput
{
    /**
     * @param  string|null  $clientKey  The Save's UUID (makes a retried create idempotent); null when editing
     * @param  string  $eatenOn  Y-m-d in the user's zone
     * @param  MealType  $mealType  Which meal of the day
     * @param  string|null  $notes  Free text
     * @param  MealSource  $source  Manual in M4; text_ai / photo_ai from M5
     * @param  list<MealItemInput>  $items  The foods, at least one
     * @param  string|null  $photoPath  The AI draft's photo; the new meal takes it only when it wins the claim on the draft
     * @param  int|null  $draftId  The AI draft this meal came from; MealWriter claims it atomically (new meals only)
     */
    public function __construct(
        public ?string $clientKey,
        public string $eatenOn,
        public MealType $mealType,
        public ?string $notes,
        public MealSource $source,
        public array $items,
        public ?string $photoPath = null,
        public ?int $draftId = null,
    ) {}
}
