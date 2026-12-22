<?php

namespace App\Modules\Nutrition\Enums;

/**
 * Where a meal came from: typed in, or estimated by the LLM from text or a photo (M5).
 */
enum MealSource: string
{
    case Manual = 'manual';
    case TextAi = 'text_ai';
    case PhotoAi = 'photo_ai';
}
