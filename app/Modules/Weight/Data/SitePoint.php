<?php

namespace App\Modules\Weight\Data;

/**
 * One chart point for a site: the date and the measured value.
 */
final readonly class SitePoint
{
    /**
     * @param  string  $date  Y-m-d
     * @param  float  $cm  Measurement in centimetres
     */
    public function __construct(
        public string $date,
        public float $cm,
    ) {}
}
