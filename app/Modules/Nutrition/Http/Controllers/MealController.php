<?php

namespace App\Modules\Nutrition\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Nutrition\Http\Requests\SaveMealRequest;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Nutrition\Services\MealWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The user's meals: log, edit, delete.
 */
class MealController extends Controller
{
    /**
     * Log a meal with its foods, then show its day; posting the same client key again saves nothing new.
     *
     * A draft_id from a ready AI estimate of the user makes it a text_ai / photo_ai meal and hands over the draft's
     * photo (once). Refused: 422 on validation (expired or foreign draft, date in the future or before 2000, unknown meal type, no foods or more than 30,
     * numbers out of range).
     */
    public function store(SaveMealRequest $request, MealWriter $writer): RedirectResponse
    {
        $meal = $writer->create($request->user(), $request->toInput());

        if ($meal->wasRecentlyCreated) {
            $request->draft()?->markConsumed();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Meal saved.')]);

        return $this->toDay($request->user(), $meal);
    }

    /**
     * Edit a meal's date, type and notes; its foods are replaced by the ones sent. Then show its day.
     *
     * Refused: 404 when the meal is not the user's; 422 as store.
     */
    public function update(SaveMealRequest $request, MealWriter $writer): RedirectResponse
    {
        $meal = $writer->update($request->meal() ?? abort(404), $request->toInput());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Meal updated.')]);

        return $this->toDay($request->user(), $meal);
    }

    /**
     * Delete a meal and its foods.
     *
     * Refused: 404 when the meal is not the user's.
     */
    public function destroy(Request $request, int $meal): RedirectResponse
    {
        $request->user()->meals()->findOrFail($meal)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Meal deleted.')]);

        return back();
    }

    /**
     * The food page for the meal's day (no date in the URL when it is today).
     */
    private function toDay(User $user, Meal $meal): RedirectResponse
    {
        $date = $meal->eaten_on->toDateString();

        return to_route('food.index', $date === $user->today()->toDateString() ? [] : ['date' => $date]);
    }
}
