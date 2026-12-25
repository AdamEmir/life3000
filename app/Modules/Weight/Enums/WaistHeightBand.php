<?php

namespace App\Modules\Weight\Enums;

/**
 * Waist-to-height ratio bands (NICE 2022). A screening marker, not a diagnosis.
 */
enum WaistHeightBand: string
{
    case Low = 'low';
    case Healthy = 'healthy';
    case Increased = 'increased';
    case High = 'high';

    /**
     * Band for a ratio already rounded to 2 decimals, so the band always matches the shown value.
     */
    public static function fromRatio(float $rounded): self
    {
        return match (true) {
            $rounded < 0.40 => self::Low,
            $rounded < 0.50 => self::Healthy,
            $rounded < 0.60 => self::Increased,
            default => self::High,
        };
    }
}
