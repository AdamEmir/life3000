<?php

namespace App\Modules\Weight\Data;

/**
 * One site's latest value, change over the range and chart points.
 */
final readonly class SiteSummary
{
    /**
     * @param  string  $site  MeasurementSite value
     * @param  float  $latestCm  Latest value in the range
     * @param  string  $latestOn  Y-m-d of the latest value
     * @param  float|null  $changeCm  Last minus first value in the range, 1 dp; null with a single value
     * @param  list<SitePoint>  $points  Values in the range, oldest first
     */
    public function __construct(
        public string $site,
        public float $latestCm,
        public string $latestOn,
        public ?float $changeCm,
        public array $points,
    ) {}
}
