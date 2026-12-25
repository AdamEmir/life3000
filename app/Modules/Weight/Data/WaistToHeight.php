<?php

namespace App\Modules\Weight\Data;

use App\Modules\Weight\Enums\WaistHeightBand;

/**
 * The waist-to-height ratio from the latest waist; a screening marker, not a diagnosis.
 */
final readonly class WaistToHeight
{
    /**
     * @param  float  $ratio  Waist divided by height, rounded to 2 dp
     * @param  WaistHeightBand  $band  Band of the rounded ratio
     * @param  float  $waistCm  The waist used
     * @param  string  $measuredOn  Y-m-d of that waist
     */
    public function __construct(
        public float $ratio,
        public WaistHeightBand $band,
        public float $waistCm,
        public string $measuredOn,
    ) {}
}
