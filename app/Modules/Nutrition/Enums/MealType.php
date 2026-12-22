<?php

namespace App\Modules\Nutrition\Enums;

use Carbon\CarbonImmutable;

/**
 * Which meal of the day a log belongs to.
 */
enum MealType: string
{
    case Breakfast = 'breakfast';
    case Lunch = 'lunch';
    case Dinner = 'dinner';
    case Snack = 'snack';

    /**
     * Order within a day: breakfast first, snack last.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Breakfast => 0,
            self::Lunch => 1,
            self::Dinner => 2,
            self::Snack => 3,
        };
    }

    /**
     * The meal type to preselect at a local clock time: 04:00-10:59 breakfast, 11:00-15:59 lunch,
     * 16:00-17:59 snack, 18:00-21:59 dinner, otherwise snack.
     */
    public static function suggestedAt(CarbonImmutable $localTime): self
    {
        return match (true) {
            $localTime->hour >= 4 && $localTime->hour < 11 => self::Breakfast,
            $localTime->hour >= 11 && $localTime->hour < 16 => self::Lunch,
            $localTime->hour >= 18 && $localTime->hour < 22 => self::Dinner,
            default => self::Snack,
        };
    }
}
