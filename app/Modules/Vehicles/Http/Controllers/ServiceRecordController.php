<?php

namespace App\Modules\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Vehicles\Http\Requests\SaveServiceRecordRequest;
use App\Modules\Vehicles\Services\ServiceRecordWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A car's service history: add, edit, delete visits.
 */
class ServiceRecordController extends Controller
{
    /**
     * Log a visit with its services.
     *
     * A draft_id from a ready receipt scan of the user makes it a receipt_ai record and hands over the draft's photo
     * (once; ServiceRecordWriter claims the draft).
     *
     * Refused: 404 when the car is not the user's; 422 on validation (a visit already on that day, km out of order
     * with the history, another user's service type, duplicate or missing items).
     */
    public function store(SaveServiceRecordRequest $request, ServiceRecordWriter $writer): RedirectResponse
    {
        $writer->save($request->vehicle(), null, $request->toInput());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Service saved.')]);

        return back();
    }

    /**
     * Edit a visit; its items are replaced by the ones sent.
     *
     * Refused: 404 when the car or the record is not the user's, or the record belongs to another car; 422 as store.
     */
    public function update(SaveServiceRecordRequest $request, ServiceRecordWriter $writer): RedirectResponse
    {
        $writer->save($request->vehicle(), $request->record(), $request->toInput());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Service updated.')]);

        return back();
    }

    /**
     * Delete a visit and its items.
     *
     * Refused: 404 when the car or the record is not the user's, or the record belongs to another car.
     */
    public function destroy(Request $request, int $vehicle, int $record): RedirectResponse
    {
        $request->user()->vehicles()->findOrFail($vehicle)->serviceRecords()->findOrFail($record)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Service deleted.')]);

        return back();
    }
}
