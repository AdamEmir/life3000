<?php

namespace App\Modules\Weight\Services;

use App\Models\User;
use App\Modules\Weight\Data\ReadingsOnDate;
use Carbon\CarbonImmutable;

/**
 * Finds the weight and waist closest to given dates, so a photo can show what the scale and tape said around it.
 */
class NearestReadings
{
    /** How many days either side of a date still count as "near". */
    private const WINDOW_DAYS = 3;

    /**
     * The weight and waist on each date, or the nearest within 3 days (the earlier day wins a tie).
     *
     * One query per table, however many dates.
     *
     * @param  list<string>  $dates  Y-m-d dates
     * @return array<string, ReadingsOnDate> keyed by date
     */
    public function forDates(User $user, array $dates): array
    {
        if ($dates === []) {
            return [];
        }

        sort($dates);
        $from = CarbonImmutable::parse($dates[0])->subDays(self::WINDOW_DAYS)->toDateString();
        $to = CarbonImmutable::parse($dates[array_key_last($dates)])->addDays(self::WINDOW_DAYS)->toDateString();

        $weights = $user->weightEntries()->whereBetween('measured_on', [$from, $to])
            ->get(['measured_on', 'weight_kg'])
            ->mapWithKeys(fn ($e) => [$e->measured_on->toDateString() => (float) $e->weight_kg])->all();
        $waists = $user->bodyMeasurements()->whereBetween('measured_on', [$from, $to])->whereNotNull('waist_cm')
            ->get(['measured_on', 'waist_cm'])
            ->mapWithKeys(fn ($m) => [$m->measured_on->toDateString() => (float) $m->waist_cm])->all();

        $result = [];
        foreach (array_unique($dates) as $date) {
            $result[$date] = new ReadingsOnDate($this->nearest($weights, $date), $this->nearest($waists, $date));
        }

        return $result;
    }

    /**
     * The value on the date or the closest day within the window, trying the earlier day first.
     *
     * @param  array<string, float>  $byDate
     */
    private function nearest(array $byDate, string $date): ?float
    {
        $day = CarbonImmutable::parse($date);

        for ($offset = 0; $offset <= self::WINDOW_DAYS; $offset++) {
            foreach ($offset === 0 ? [0] : [-$offset, $offset] as $shift) {
                $key = $day->addDays($shift)->toDateString();
                if (isset($byDate[$key])) {
                    return $byDate[$key];
                }
            }
        }

        return null;
    }
}
