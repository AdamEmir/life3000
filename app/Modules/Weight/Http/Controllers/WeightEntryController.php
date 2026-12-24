<?php

namespace App\Modules\Weight\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Weight\Data\LatestWeight;
use App\Modules\Weight\Data\WeightEntryData;
use App\Modules\Weight\Enums\WeightRange;
use App\Modules\Weight\Http\Requests\StoreWeightEntryRequest;
use App\Modules\Weight\Http\Requests\UpdateWeightEntryRequest;
use App\Modules\Weight\Services\GoalEstimator;
use App\Modules\Weight\Services\WeightTrend;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Weight log: list, chart series, create/replace, edit, delete.
 */
class WeightEntryController extends Controller
{
    /**
     * Show the weight page: paginated entries, chart series for the range, latest weight and change.
     *
     * Entries are WeightEntryData rows inside Laravel's paginator envelope; props are camelCase.
     * Unknown range values fall back to 3 months. goalEstimate is the GoalEstimate DTO.
     */
    public function index(Request $request, WeightTrend $trend, GoalEstimator $estimator): Response
    {
        $user = $request->user();
        $range = WeightRange::tryFrom((string) $request->query('range')) ?? WeightRange::ThreeMonths;
        $since = $range->since($user->today());

        // Fetch 6 extra days so the 7-day average at the range start is complete; series() drops them.
        $inRange = $user->weightEntries()
            ->when($since, fn ($q) => $q->whereDate('measured_on', '>=', $since->subDays(6)->toDateString()))
            ->orderBy('measured_on')
            ->get();

        $series = $trend->series($inRange, $since);

        return Inertia::render('weight/Index', [
            'entries' => $user->weightEntries()->orderByDesc('measured_on')->paginate(30)->withQueryString()
                ->through(WeightEntryData::fromEntry(...)),
            'series' => $series,
            'range' => $range->value,
            'latest' => LatestWeight::fromEntry($user->latestWeightEntry),
            'change' => $series === [] ? null : round(end($series)->weightKg - $series[0]->weightKg, 2),
            'goalKg' => $user->profile?->goal_weight_kg === null ? null : (float) $user->profile->goal_weight_kg,
            'goalEstimate' => $estimator->estimate($user),
            'today' => $user->today()->toDateString(),
        ]);
    }

    /**
     * Log a weight; saving again for the same day replaces that day's entry.
     *
     * Refused: 422 on validation (future date, weight outside 20-400 kg).
     */
    public function store(StoreWeightEntryRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $request->user()->weightEntries()->updateOrCreate(
            ['measured_on' => $data['measured_on']],
            $data,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Weight saved.')]);

        return back();
    }

    /**
     * Edit an entry.
     *
     * Refused: 404 when the entry is not the user's; 422 on validation.
     */
    public function update(UpdateWeightEntryRequest $request, int $entry): RedirectResponse
    {
        $request->user()->weightEntries()->findOrFail($entry)->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Weight updated.')]);

        return back();
    }

    /**
     * Delete an entry.
     *
     * Refused: 404 when the entry is not the user's.
     */
    public function destroy(Request $request, int $entry): RedirectResponse
    {
        $request->user()->weightEntries()->findOrFail($entry)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Weight deleted.')]);

        return back();
    }
}
