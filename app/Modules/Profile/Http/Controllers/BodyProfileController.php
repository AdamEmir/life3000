<?php

namespace App\Modules\Profile\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Profile\Data\BodyStats;
use App\Modules\Profile\Data\ProfileData;
use App\Modules\Profile\Enums\ActivityLevel;
use App\Modules\Profile\Enums\Goal;
use App\Modules\Profile\Enums\Sex;
use App\Modules\Profile\Http\Requests\UpdateBodyProfileRequest;
use App\Modules\Profile\Services\TargetCalculator;
use App\Modules\Weight\Data\LatestWeight;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Body profile settings: stats, goal and daily calorie/macro targets.
 */
class BodyProfileController extends Controller
{
    private const TARGET_FIELDS = ['target_kcal', 'target_protein_g', 'target_carbs_g', 'target_fat_g'];

    /**
     * Show the body profile form with the saved profile (ProfileData or null) and the latest weight
     * (LatestWeight or null). Props are camelCase; the form fields posted back stay snake_case.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $profile = $user->profile;

        return Inertia::render('settings/Body', [
            'profile' => $profile === null ? null : ProfileData::fromProfile($profile),
            'latestWeight' => LatestWeight::fromEntry($user->latestWeightEntry),
            'sexes' => array_column(Sex::cases(), 'value'),
            'activityLevels' => array_column(ActivityLevel::cases(), 'value'),
            'goals' => array_column(Goal::cases(), 'value'),
        ]);
    }

    /**
     * Save the profile; when any of the four targets is empty, all four are recalculated.
     *
     * A typed current weight is logged as today's weight entry (replacing that day's entry) and used for the
     * calculation; otherwise the latest logged weight is used.
     * Refused: 422 on validation, and 422 on current_weight_kg when targets need calculating but no weight exists.
     */
    public function update(UpdateBodyProfileRequest $request, TargetCalculator $calculator): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $currentWeight = $data['current_weight_kg'] ?? null;
        unset($data['current_weight_kg']);

        $needsCalculation = collect(self::TARGET_FIELDS)->contains(fn (string $f) => ($data[$f] ?? null) === null);

        if ($needsCalculation) {
            $weight = $currentWeight !== null
                ? (float) $currentWeight
                : $user->latestWeightEntry?->weight_kg;

            if ($weight === null) {
                throw ValidationException::withMessages([
                    'current_weight_kg' => __('Enter your current weight so the targets can be calculated.'),
                ]);
            }

            $targets = $calculator->calculate(new BodyStats(
                Sex::from($data['sex']),
                (int) $data['height_cm'],
                (int) $user->today()->diffInYears($data['birth_date'], true),
                (float) $weight,
                ActivityLevel::from($data['activity_level']),
                Goal::from($data['goal']),
            ));

            $data['target_kcal'] = $targets->kcal;
            $data['target_protein_g'] = $targets->proteinG;
            $data['target_carbs_g'] = $targets->carbsG;
            $data['target_fat_g'] = $targets->fatG;
        }

        if ($currentWeight !== null) {
            $user->weightEntries()->updateOrCreate(
                ['measured_on' => $user->today()->toDateString()],
                ['weight_kg' => $currentWeight],
            );
        }

        $user->profile()->updateOrCreate([], $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Body profile saved.')]);

        return back();
    }
}
