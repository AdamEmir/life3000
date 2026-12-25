<?php

namespace App\Modules\Weight\Enums;

/**
 * The body sites a user can measure, in display order.
 */
enum MeasurementSite: string
{
    case Waist = 'waist';
    case Hip = 'hip';
    case Chest = 'chest';
    case Arm = 'arm';
    case Neck = 'neck';
    case Thigh = 'thigh';

    /**
     * Every site's body_measurements column, in display order.
     *
     * @return list<string>
     */
    public static function columns(): array
    {
        return array_map(fn (self $site) => $site->column(), self::cases());
    }

    /**
     * The body_measurements column holding this site (e.g. waist_cm).
     */
    public function column(): string
    {
        return $this->value.'_cm';
    }

    /**
     * Smallest plausible value in centimetres.
     */
    public function min(): float
    {
        return match ($this) {
            self::Waist => 40,
            self::Hip, self::Chest => 50,
            self::Arm => 15,
            self::Neck => 20,
            self::Thigh => 25,
        };
    }

    /**
     * Largest plausible value in centimetres.
     */
    public function max(): float
    {
        return match ($this) {
            self::Waist, self::Hip, self::Chest => 200,
            self::Arm, self::Neck => 70,
            self::Thigh => 100,
        };
    }
}
