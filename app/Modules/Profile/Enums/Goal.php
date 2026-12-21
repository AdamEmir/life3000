<?php

namespace App\Modules\Profile\Enums;

/**
 * Weight goal that shifts the daily calorie target.
 */
enum Goal: string
{
    case Lose = 'lose';
    case Maintain = 'maintain';
    case Gain = 'gain';

    /**
     * Calories added to (or taken off) maintenance per day.
     */
    public function kcalAdjustment(): int
    {
        return match ($this) {
            self::Lose => -500,
            self::Maintain => 0,
            self::Gain => 300,
        };
    }
}
