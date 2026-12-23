<?php

namespace App\Modules\Vehicles\Data;

use App\Modules\Vehicles\Models\ServiceType;

/**
 * A service the user can pick: from the catalogue or their own.
 */
final readonly class ServiceTypeData
{
    /**
     * @param  int  $id  Service type id
     * @param  string  $name  Name in the user's language (custom names as typed)
     * @param  string|null  $key  Catalogue key, e.g. engine_oil; null for the user's own type
     * @param  bool  $isCustom  The user's own type (deletable)
     * @param  int|null  $defaultIntervalKm  Interval used when a car starts tracking it
     * @param  int|null  $defaultIntervalMonths  Interval used when a car starts tracking it
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $key,
        public bool $isCustom,
        public ?int $defaultIntervalKm,
        public ?int $defaultIntervalMonths,
    ) {}

    /**
     * Build from a service type.
     */
    public static function fromType(ServiceType $type): self
    {
        return new self(
            $type->id,
            $type->displayName(),
            $type->key,
            $type->isCustom(),
            $type->default_interval_km,
            $type->default_interval_months,
        );
    }
}
