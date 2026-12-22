<?php

namespace App\Http\Controllers;

use App\Modules\Profile\Data\DailyTargets;
use App\Modules\Vehicles\Services\UpcomingServices;
use App\Modules\Weight\Data\LatestWeight;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Today page: daily targets, latest weight and its 7-day change, and the most urgent car service.
 */
class TodayController extends Controller
{
    /**
     * Show the Today page.
     *
     * Props: targets (null until the body profile is saved), latestWeight (null without entries) and
     * weightChange7d: latest weight minus the newest entry dated at least 7 days before the latest entry's date
     * (null when no such entry exists); nextService: the most urgent car service with history (null without one) and
     * hasVehicles. Everything is read through the signed-in user's relations.
     */
    public function __invoke(Request $request, UpcomingServices $upcoming): Response
    {
        $user = $request->user();
        $profile = $user->profile;
        $latest = $user->latestWeightEntry;

        $change = null;
        if ($latest !== null) {
            $earlier = $user->weightEntries()
                ->whereDate('measured_on', '<=', $latest->measured_on->subDays(7)->toDateString())
                ->orderByDesc('measured_on')
                ->first();

            $change = $earlier === null ? null : round((float) $latest->weight_kg - (float) $earlier->weight_kg, 2);
        }

        return Inertia::render('Dashboard', [
            'targets' => $profile === null ? null : new DailyTargets(
                $profile->target_kcal,
                $profile->target_protein_g,
                $profile->target_carbs_g,
                $profile->target_fat_g,
            ),
            'latestWeight' => LatestWeight::fromEntry($latest),
            'weightChange7d' => $change,
            'nextService' => $upcoming->mostUrgentFor($user),
            'hasVehicles' => $user->vehicles()->exists(),
        ]);
    }
}
