<?php

namespace App\Modules\Vehicles\Rules;

use App\Modules\Vehicles\Models\Vehicle;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use Throwable;

/**
 * An odometer value must fit the car's history: no lower than any earlier point, no higher than any later one, and
 * close to a point of the other kind on the same day.
 *
 * Points are the car's odometer readings and service-record km. A same-day point of the same kind is the one being
 * replaced (a reading) or cannot exist (one record per day), so it is skipped. A reading and a service on one day may
 * differ a little, but not by more than SAME_DAY_TOLERANCE_KM. One bad value would break every due date.
 */
class FitsOdometerHistory implements ValidationRule
{
    /** How far a reading and a service on the same day may differ. */
    public const int SAME_DAY_TOLERANCE_KM = 1000;

    /**
     * @param  Vehicle  $vehicle  The car the value belongs to
     * @param  mixed  $on  The submitted date (validated separately; an unparsable one skips this rule)
     * @param  'reading'|'record'  $source  What is being saved: an odometer reading or a service record
     * @param  int|null  $ignoreRecordId  A service record being edited, left out of the comparison
     */
    public function __construct(
        private readonly Vehicle $vehicle,
        private readonly mixed $on,
        private readonly string $source,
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
        $points = $this->points();
        $params = fn (array $p) => ['km' => number_format($p[1]), 'date' => self::displayDate($p[0])];

        $earlier = $points->filter(fn (array $p) => $p[0] < $on)->sortBy(fn (array $p) => [-$p[1], $p[0]])->first();
        if ($earlier !== null && $km < $earlier[1]) {
            $fail(__('Must be at least :km km: that was recorded on :date.', $params($earlier)));

            return;
        }

        $later = $points->filter(fn (array $p) => $p[0] > $on)->sortBy(fn (array $p) => [$p[1], $p[0]])->first();
        if ($later !== null && $km > $later[1]) {
            $fail(__('Must be at most :km km: that was recorded on :date.', $params($later)));

            return;
        }

        $sameDay = $points->filter(fn (array $p) => $p[0] === $on && $p[2] !== $this->source)
            ->sortByDesc(fn (array $p) => abs($p[1] - $km))->first();
        if ($sameDay !== null && abs($sameDay[1] - $km) > self::SAME_DAY_TOLERANCE_KM) {
            $fail(__('Must be close to :km km: that was recorded on :date.', $params($sameDay)));
        }
    }

    /**
     * A Y-m-d date as the pages show it in the current language ("Dec 1, 2026", "1 Dis 2026").
     *
     * Uses ICU's day, short month and year skeleton, the same as formatDate() in resources/js/lib/format.ts.
     */
    private static function displayDate(string $ymd): string
    {
        $locale = app()->getLocale();
        $pattern = (new IntlDatePatternGenerator($locale))->getBestPattern('yMMMd');
        $formatter = $pattern === false
            ? new IntlDateFormatter($locale, IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE, 'UTC')
            : new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, $pattern);
        $formatted = $formatter->format(CarbonImmutable::parse($ymd, 'UTC'));

        return $formatted === false ? $ymd : $formatted;
    }

    /**
     * The car's odometer points as [Y-m-d, km, source], leaving out the record being edited.
     *
     * @return Collection<int, array{0: string, 1: int, 2: string}>
     */
    private function points(): Collection
    {
        $readings = $this->vehicle->odometerReadings()->get(['read_on', 'km'])
            ->map(fn ($r) => [$r->read_on->toDateString(), $r->km, 'reading']);
        $records = $this->vehicle->serviceRecords()
            ->when($this->ignoreRecordId, fn ($q, $id) => $q->whereKeyNot($id))
            ->get(['serviced_on', 'odometer_km'])
            ->map(fn ($r) => [$r->serviced_on->toDateString(), $r->odometer_km, 'record']);

        return $readings->toBase()->concat($records)->values();
    }
}
