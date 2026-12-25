<?php

namespace App\Modules\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Vehicles\Http\Requests\UpdateRoadTaxRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Sets a car's road tax expiry date from its page ("Renewed").
 */
class RoadTaxController extends Controller
{
    /**
     * Save the new expiry date.
     *
     * Refused: 404 when the car is not the user's; 422 on validation.
     */
    public function update(UpdateRoadTaxRequest $request, int $vehicle): RedirectResponse
    {
        $request->user()->vehicles()->findOrFail($vehicle)->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Road tax date saved.')]);

        return back();
    }
}
