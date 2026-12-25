<?php

namespace App\Modules\Reminders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reminders\Http\Requests\UpdateQuietHoursRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Settings -> Notifications: the signed-in user's quiet hours.
 */
class QuietHoursController extends Controller
{
    /**
     * Save quiet hours (both columns null when turned off).
     * Refused: 422 when a time is missing, off the quarter hour, equal to the other, or the span exceeds the maximum.
     */
    public function update(UpdateQuietHoursRequest $request): RedirectResponse
    {
        $quiet = $request->quietHours();

        $request->user()->update(['quiet_from' => $quiet->from, 'quiet_until' => $quiet->until]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Quiet hours saved.')]);

        return redirect()->route('notifications.edit');
    }
}
