<?php

namespace App\Modules\Nutrition\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Nutrition\Http\Requests\SaveSavedFoodRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The user's saved foods ("My foods"): save, edit, remove. Logged meals keep their own copy of a food.
 */
class SavedFoodController extends Controller
{
    /**
     * Save a food for quick logging.
     *
     * Refused: 422 on validation (name taken, numbers out of range).
     */
    public function store(SaveSavedFoodRequest $request): RedirectResponse
    {
        $request->user()->savedFoods()->create($request->attributesToSave());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved to My foods.')]);

        return back();
    }

    /**
     * Edit a saved food.
     *
     * Refused: 404 when it is not the user's; 422 as store.
     */
    public function update(SaveSavedFoodRequest $request): RedirectResponse
    {
        ($request->food() ?? abort(404))->update($request->attributesToSave());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('My food updated.')]);

        return back();
    }

    /**
     * Remove a saved food; meals already logged are not touched.
     *
     * Refused: 404 when it is not the user's.
     */
    public function destroy(Request $request, int $savedFood): RedirectResponse
    {
        $request->user()->savedFoods()->findOrFail($savedFood)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed from My foods.')]);

        return back();
    }
}
