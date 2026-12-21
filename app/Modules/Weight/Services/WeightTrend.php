<?php

namespace App\Modules\Weight\Services;

use App\Modules\Weight\Data\WeightPoint;
use App\Modules\Weight\Models\WeightEntry;
use Illuminate\Support\Collection;

/**
 * Builds the chart series with a 7-day moving average.
 */
class WeightTrend
{
    /**
     * Series sorted by date; average7d is the mean of entries within the 7
     * calendar days ending on that date (inclusive), rounded to 2 dp.
     *
     * @param  Collection<int, WeightEntry>  $entries
     * @return list<WeightPoint>
     */
    public function series(Collection $entries): array
    {
        $sorted = $entries->sortBy(fn (WeightEntry $e) => $e->measured_on->toDateString())->values();

        return array_values($sorted->map(function (WeightEntry $entry) use ($sorted) {
            $from = $entry->measured_on->subDays(6);
            $window = $sorted->filter(fn (WeightEntry $e) => $e->measured_on >= $from && $e->measured_on <= $entry->measured_on);

            return new WeightPoint(
                $entry->measured_on->toDateString(),
                (float) $entry->weight_kg,
                round((float) $window->avg(fn (WeightEntry $e) => (float) $e->weight_kg), 2),
            );
        })->all());
    }
}
