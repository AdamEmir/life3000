<?php

namespace App\Modules\Vehicles\Rules;

use App\Modules\Vehicles\Models\Vehicle;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/**
 * An odometer value must fit the car's history: no lower than any earlier point, no higher than any later one.
 *
 * Points are the car's odometer readings and service-record km. Points on the same day are ignored (a same-day
 * reading is replaced; a reading and a service on one day may differ). One bad value would break every due date.
 */
class FitsOdometerHistory implements ValidationRule
{
    /**
     * @param  Vehicle  $vehicle  The car the value belongs to
     * @param  mixed  $on  The submitted date (validated separately; an unparsable one skips this rule)
     * @param  int|null  $ignoreReadingId  A reading being edited, left out of the comparison
     * @param  int|null  $ignoreRecordId  A service record being edited, left out of the comparison
     */
    public function __construct(
        private readonly Vehicle $vehicle,
        private readonly mixed $on,
        private readonly ?int $ignoreReadingId = null,
        private readonly ?int $ignoreRecordId = null,
    ) {}

    /**
     * Fail with the conflicting km and date, so the user sees which value to check.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value) || ! is_string($this->on)) {
            return;
        }

        try {
            $on = CarbonImmutable::parse($this->on)->toDateString();
        } catch (Throwable) {
            return;
        }

        $km = (int) $value;
        $points = $this->vehicle->odometerReadings()
            ->when($this->ignoreReadingId, fn ($q, $id) => $q->whereKeyNot($id))
            ->get(['read_on', 'km'])
            ->map(fn ($r) => [$r->read_on->toDateString(), $r->km])
            ->concat($this->vehicle->serviceRecords()
                ->when($this->ignoreRecordId, fn ($q, $id) => $q->whereKeyNot($id))
                ->get(['serviced_on', 'odometer_km'])
                ->map(fn ($r) => [$r->serviced_on->toDateString(), $r->odometer_km]));

        $earlier = $points->filter(fn (array $p) => $p[0] < $on)->sortBy(fn (array $p) => [-$p[1], $p[0]])->first();
        if ($earlier !== null && $km < $earlier[1]) {
            $fail(__('Must be at least :km km: that was recorded on :date.', ['km' => number_format($earlier[1]), 'date' => $earlier[0]]));

            return;
        }

        $later = $points->filter(fn (array $p) => $p[0] > $on)->sortBy(fn (array $p) => [$p[1], $p[0]])->first();
        if ($later !== null && $km > $later[1]) {
            $fail(__('Must be at most :km km: that was recorded on :date.', ['km' => number_format($later[1]), 'date' => $later[0]]));
        }
    }
}
