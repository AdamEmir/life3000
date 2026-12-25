<?php

namespace App\Modules\Vehicles\Data;

use App\Modules\Vehicles\Enums\RoadTaxStatus;
use App\Modules\Vehicles\Models\Vehicle;
use Carbon\CarbonImmutable;

/**
 * A car's road tax as shown on its page and in the list.
 */
final readonly class RoadTaxData
{
    /**
     * @param  string|null  $expiresOn  Expiry date (Y-m-d), null when not set
     * @param  string  $status  not_set, valid, expiring_soon or expired
     * @param  int|null  $daysLeft  Whole days from the user's today; negative when expired
     */
    public function __construct(
        public ?string $expiresOn,
        public string $status,
        public ?int $daysLeft,
    ) {}

    /**
     * Build from a car against the user's today.
     */
    public static function of(Vehicle $vehicle, CarbonImmutable $today): self
    {
        $expires = $vehicle->road_tax_expires_on;

        return new self(
            $expires?->toDateString(),
            RoadTaxStatus::of($expires, $today)->value,
            $expires === null ? null : RoadTaxStatus::daysLeft($expires, $today),
        );
    }
}
