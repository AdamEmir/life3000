<?php

namespace App\Modules\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Vehicles\Http\Requests\UpdateScheduleRequest;
use App\Modules\Vehicles\Models\ServiceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Which services a car tracks, and how often.
 */
class VehicleScheduleController extends Controller
{
    /**
     * Track a service on this car, or change its interval.
     *
     * Refused: 404 when the car is not the user's or the service type is another user's; 422 without any interval.
     */
    public function update(UpdateScheduleRequest $request, int $vehicle, int $serviceType): RedirectResponse
    {
        $user = $request->user();
        $car = $user->vehicles()->findOrFail($vehicle);
        $type = ServiceType::visibleTo($user)->findOrFail($serviceType);

        $car->schedules()->updateOrCreate(['service_type_id' => $type->id], [
            'interval_km' => $request->validated('interval_km'),
            'interval_months' => $request->validated('interval_months'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Schedule saved.')]);

        return back();
    }

    /**
     * Stop tracking a service on this car; its service history stays.
     *
     * Refused: 404 when the car is not the user's or does not track that service.
     */
    public function destroy(Request $request, int $vehicle, int $serviceType): RedirectResponse
    {
        $request->user()->vehicles()->findOrFail($vehicle)
            ->schedules()->where('service_type_id', $serviceType)->firstOrFail()->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('No longer tracked.')]);

        return back();
    }
}
