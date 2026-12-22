<?php

namespace App\Modules\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Vehicles\Http\Requests\StoreServiceTypeRequest;
use App\Modules\Vehicles\Models\ServiceRecordItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The user's own service types (the catalogue cannot be changed).
 */
class ServiceTypeController extends Controller
{
    /**
     * Add a service type, available to all of the user's cars.
     *
     * Refused: 422 on validation (a name the user already has).
     */
    public function store(StoreServiceTypeRequest $request): RedirectResponse
    {
        $request->user()->serviceTypes()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Service type added.')]);

        return back();
    }

    /**
     * Delete an unused service type (and any schedules tracking it).
     *
     * Refused: 404 for a catalogue type or another user's; 422 when the history uses it.
     */
    public function destroy(Request $request, int $serviceType): RedirectResponse
    {
        $type = $request->user()->serviceTypes()->findOrFail($serviceType);

        if (ServiceRecordItem::query()->where('service_type_id', $type->id)->exists()) {
            throw ValidationException::withMessages(['service_type' => __('This service is used in your history.')]);
        }

        $type->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Service type deleted.')]);

        return back();
    }
}
