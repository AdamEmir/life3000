<?php

namespace App\Modules\Nutrition\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The logging streak: consecutive local days with at least one meal. Only meals count (never water), and only the
 * user's own, read through `$user->meals()`.
 */
class LoggingStreak
{
    /**
     * Days in a row with a meal, ending today, or yesterday while today is still open. Zero after two empty days.
     * One query: the distinct meal dates up to today, newest first, read lazily and stopped at the first gap.
     */
    public function current(User $user): int
    {
        $today = $user->today();
        $dates = $user->meals()
            ->where('eaten_on', '<=', $today->toDateString())
            ->select('eaten_on')
            ->distinct()
            ->orderByDesc('eaten_on')
            ->toBase()
            ->cursor();

        $expected = null;
        $count = 0;

        foreach ($dates as $row) {
            $date = CarbonImmutable::parse($row->eaten_on, $today->getTimezone())->startOfDay();

            if ($expected === null) {
                // The newest logged day must be today or yesterday, else the streak is already over.
                if ($date->lessThan($today->subDay())) {
                    return 0;
                }
                $expected = $date;
            } elseif (! $date->equalTo($expected)) {
                break;
            }

            $count++;
            $expected = $expected->subDay();
        }

        return $count;
    }

    /**
     * The days from $from to $to (inclusive) with a meal, as Y-m-d, ascending.
     *
     * @return list<string>
     */
    public function loggedDates(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = $user->meals()
            ->whereBetween('eaten_on', [$from->toDateString(), $to->toDateString()])
            ->select('eaten_on')
            ->distinct()
            ->orderBy('eaten_on')
            ->toBase()
            ->pluck('eaten_on')
            ->map(fn ($date) => substr((string) $date, 0, 10))
            ->all();

        return array_values($dates);
    }
}
