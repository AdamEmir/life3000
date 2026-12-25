<?php

namespace App\Modules\Weight\Data;

/**
 * The weight and waist nearest a date (within 3 days).
 */
final readonly class ReadingsOnDate
{
    /**
     * @param  float|null  $weightKg  Nearest weight, null when none within 3 days
     * @param  float|null  $waistCm  Nearest waist, null when none within 3 days
     */
    public function __construct(
        public ?float $weightKg,
        public ?float $waistCm,
    ) {}
}
