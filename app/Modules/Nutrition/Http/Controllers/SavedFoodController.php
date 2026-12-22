<?php

namespace App\Modules\Nutrition\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Nutrition\Http\Requests\SaveSavedFoodRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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
        $this->orNameTaken(fn () => $request->user()->savedFoods()->create($request->attributesToSave()));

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
        $food = $request->food() ?? abort(404);

        $this->orNameTaken(fn () => $food->update($request->attributesToSave()));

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

    /**
     * Run a write; when a parallel Save took the name between validation and insert, answer as a 422 name error
     * (the same one as the form request) instead of a 500.
     *
     * @param  callable(): mixed  $write
     */
    private function orNameTaken(callable $write): void
    {
        try {
            $write();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('You already have a food with this name.')]);
        }
    }
}
