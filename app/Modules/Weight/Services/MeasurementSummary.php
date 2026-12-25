<?php

namespace App\Modules\Weight\Services;

use App\Models\User;
use App\Modules\Weight\Data\SitePoint;
use App\Modules\Weight\Data\SiteSummary;
use App\Modules\Weight\Data\WaistToHeight;
use App\Modules\Weight\Enums\MeasurementSite;
use App\Modules\Weight\Enums\WaistHeightBand;
use App\Modules\Weight\Models\BodyMeasurement;
use Illuminate\Support\Collection;

/**
 * Per-site summaries and the waist-to-height ratio.
 */
class MeasurementSummary
{
    /**
     * Summaries for every site with at least one value, in display order.
     *
     * @param  Collection<int, BodyMeasurement>  $inRange  Rows in the range, any order
     * @return list<SiteSummary>
     */
    public function sites(Collection $inRange): array
    {
        $sorted = $inRange->sortBy(fn (BodyMeasurement $m) => $m->measured_on->toDateString())->values();
        $summaries = [];

        foreach (MeasurementSite::cases() as $site) {
            $column = $site->column();
            $points = array_values($sorted
                ->filter(fn (BodyMeasurement $m) => $m->{$column} !== null)
                ->map(fn (BodyMeasurement $m) => new SitePoint($m->measured_on->toDateString(), (float) $m->{$column}))
                ->all());

            if ($points === []) {
                continue;
            }

            $first = $points[0];
            $last = end($points);

            $summaries[] = new SiteSummary(
                $site->value,
                $last->cm,
                $last->date,
                count($points) > 1 ? round($last->cm - $first->cm, 1) : null,
                $points,
            );
        }

        return $summaries;
    }

    /**
     * Latest waist of all time over the profile height; the band comes from the rounded ratio.
     * Null without a profile height or any waist.
     */
    public function waistToHeight(User $user): ?WaistToHeight
    {
        $height = $user->profile?->height_cm;
        if (! $height) {
            return null;
        }

        $latest = $user->bodyMeasurements()->whereNotNull('waist_cm')->orderByDesc('measured_on')->first();
        if ($latest === null) {
            return null;
        }

        $waist = (float) $latest->waist_cm;
        $ratio = round($waist / $height, 2);

        return new WaistToHeight($ratio, WaistHeightBand::fromRatio($ratio), $waist, $latest->measured_on->toDateString());
    }
}
