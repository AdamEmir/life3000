<?php

namespace App\Modules\Weight\Services;

use App\Modules\Weight\Data\WeightPoint;
use App\Modules\Weight\Models\WeightEntry;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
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
     * Runs in O(n) with a sliding window over day numbers. Entries before
     * $from still feed the averages of later points but are not returned,
     * so a chart range starting at $from gets a full 7-day average from day one.
     *
     * @param  Collection<int, WeightEntry>  $entries
     * @param  CarbonImmutable|null  $from  First date to return, or null for all
     * @return list<WeightPoint>
     */
    public function series(Collection $entries, ?CarbonImmutable $from = null): array
    {
        $rows = $entries
            ->map(fn (WeightEntry $e) => [$e->measured_on->toDateString(), (float) $e->weight_kg])
            ->sortBy(fn (array $row) => $row[0])
            ->values()
            ->all();

        $dayNumber = fn (string $date): int => intdiv((new DateTimeImmutable($date, new DateTimeZone('UTC')))->getTimestamp(), 86400);
        $fromDate = $from?->toDateString();

        $points = [];
        $start = 0;
        $sum = 0.0;

        foreach ($rows as $i => [$date, $kg]) {
            $day = $dayNumber($date);
            $sum += $kg;

            while ($dayNumber($rows[$start][0]) < $day - 6) {
                $sum -= $rows[$start][1];
                $start++;
            }

            if ($fromDate !== null && $date < $fromDate) {
                continue;
            }

            $points[] = new WeightPoint($date, $kg, round($sum / ($i - $start + 1), 2));
        }

        return $points;
    }
}
