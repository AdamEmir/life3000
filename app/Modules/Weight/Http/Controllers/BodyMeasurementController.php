<?php

namespace App\Modules\Weight\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Weight\Data\BodyMeasurementData;
use App\Modules\Weight\Enums\MeasurementSite;
use App\Modules\Weight\Enums\WeightRange;
use App\Modules\Weight\Http\Requests\StoreBodyMeasurementRequest;
use App\Modules\Weight\Http\Requests\UpdateBodyMeasurementRequest;
use App\Modules\Weight\Services\MeasurementSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Body measurements: list, per-site summaries, merge-on-save, edit, delete.
 */
class BodyMeasurementController extends Controller
{
    /**
     * Show the measurements page.
     *
     * Props: entries (paginated BodyMeasurementData, 30, newest first), sites (SiteSummary list for the range),
     * range (unknown values fall back to 3m), ratio (WaistToHeight or null), hasHeight, today.
     */
    public function index(Request $request, MeasurementSummary $summary): Response
    {
        $user = $request->user();
        $range = WeightRange::tryFrom((string) $request->query('range')) ?? WeightRange::ThreeMonths;
        $since = $range->since($user->today());

        $inRange = $user->bodyMeasurements()
            ->when($since, fn ($q) => $q->whereDate('measured_on', '>=', $since->toDateString()))
            ->orderBy('measured_on')
            ->get();

        return Inertia::render('weight/Measurements', [
            'entries' => $user->bodyMeasurements()->orderByDesc('measured_on')->paginate(30)->withQueryString()
                ->through(BodyMeasurementData::fromModel(...)),
            'sites' => $summary->sites($inRange),
            'range' => $range->value,
            'ratio' => $summary->waistToHeight($user),
            'hasHeight' => $user->profile?->height_cm !== null,
            'today' => $user->today()->toDateString(),
        ]);
    }

    /**
     * Log measurements; saving again for the same day merges: only the sites sent with a value change.
     *
     * Refused: 422 on validation (future date, no site, out-of-range value).
     */
    public function store(StoreBodyMeasurementRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $sites = [];
        foreach (MeasurementSite::cases() as $site) {
            if (($data[$site->column()] ?? null) !== null) {
                $sites[$site->column()] = $data[$site->column()];
            }
        }
        $note = $data['note'] ?? null;
        $fill = $sites + ($note !== null && $note !== '' ? ['note' => $note] : []);

        $row = $request->user()->bodyMeasurements()->createOrFirst(['measured_on' => $data['measured_on']], $fill);

        if (! $row->wasRecentlyCreated) {
            $row->update($fill);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Measurements saved.')]);

        return back();
    }

    /**
     * Replace a day's measurements exactly as sent (a blank site is cleared).
     *
     * Refused: 404 when the row is not the user's; 422 on validation.
     */
    public function update(UpdateBodyMeasurementRequest $request, int $measurement): RedirectResponse
    {
        $data = $request->validated();
        foreach (MeasurementSite::cases() as $site) {
            $data[$site->column()] ??= null;
        }
        $data['note'] ??= null;

        $request->user()->bodyMeasurements()->findOrFail($measurement)->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Measurements updated.')]);

        return back();
    }

    /**
     * Delete a day's measurements.
     *
     * Refused: 404 when the row is not the user's.
     */
    public function destroy(Request $request, int $measurement): RedirectResponse
    {
        $request->user()->bodyMeasurements()->findOrFail($measurement)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Measurements deleted.')]);

        return back();
    }
}
