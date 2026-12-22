<?php

namespace App\Modules\Vehicles\Services;

use App\Modules\Vehicles\Data\OdometerPoint;
use App\Modules\Vehicles\Data\OdometerTrend;

/**
 * Current odometer and average km per day from a car's known odometer points.
 */
class OdometerStats
{
    /** Only points this many days before the latest count towards the average. */
    private const int WINDOW_DAYS = 365;

    /** A shorter history gives no average: a few days say little about a car's use. */
    private const int MIN_SPAN_DAYS = 7;

    /**
     * Work out the trend in one pass.
     *
     * The current km is the newest point's (the highest km when a day has two, e.g. a reading and a service). The
     * average is the km driven between the oldest point in the last year and the newest, per day, to 1 decimal; it is
     * null (never 0) when that rounds to zero or less.
     *
     * @param  iterable<OdometerPoint>  $points  In any order
     */
    public function trend(iterable $points): OdometerTrend
    {
        $points = is_array($points) ? $points : iterator_to_array($points, false);
        if ($points === []) {
            return new OdometerTrend(0, null);
        }

        $latest = $points[0];
        foreach ($points as $p) {
            if ($p->on > $latest->on || ($p->on == $latest->on && $p->km > $latest->km)) {
                $latest = $p;
            }
        }

        $windowStart = $latest->on->subDays(self::WINDOW_DAYS);
        $earliest = $latest;
        foreach ($points as $p) {
            if ($p->on >= $windowStart && ($p->on < $earliest->on || ($p->on == $earliest->on && $p->km < $earliest->km))) {
                $earliest = $p;
            }
        }

        $span = (int) $earliest->on->diffInDays($latest->on);
        $perDay = $span >= self::MIN_SPAN_DAYS ? round(($latest->km - $earliest->km) / $span, 1) : 0.0;

        // Below 0.05 km/day the rounded average is 0: treat it as no average, never as a zero to divide by.
        return new OdometerTrend($latest->km, $perDay > 0 ? $perDay : null);
    }
}
