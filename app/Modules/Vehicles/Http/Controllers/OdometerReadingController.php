<?php

namespace App\Modules\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Vehicles\Http\Requests\StoreOdometerReadingRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Odometer readings of a car.
 */
class OdometerReadingController extends Controller
{
    /**
     * Log a reading; logging again for the same day replaces that day's reading.
     *
     * Refused: 404 when the car is not the user's; 422 on validation (future date, km out of order with the history).
     */
    public function store(StoreOdometerReadingRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $request->vehicle()->odometerReadings()->updateOrCreate(['read_on' => $data['read_on']], ['km' => $data['km']]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Odometer saved.')]);

        return back();
    }

    /**
     * Delete a reading.
     *
     * Refused: 404 when the car or the reading is not the user's, or the reading belongs to another car.
     */
    public function destroy(Request $request, int $vehicle, int $reading): RedirectResponse
    {
        $request->user()->vehicles()->findOrFail($vehicle)->odometerReadings()->findOrFail($reading)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reading deleted.')]);

        return back();
    }
}
