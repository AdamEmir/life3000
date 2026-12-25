<?php

namespace App\Modules\Reminders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reminders\Data\PushDeviceData;
use App\Modules\Reminders\Data\QuietHoursData;
use App\Modules\Reminders\Data\ReminderPreferenceData;
use App\Modules\Reminders\Http\Requests\UpdateReminderPreferencesRequest;
use App\Modules\Reminders\Services\PushSetup;
use App\Modules\Reminders\Services\ReminderPreferences;
use App\Modules\Reminders\Services\ReminderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings -> Notifications: this account's devices and reminder choices.
 */
class NotificationSettingsController extends Controller
{
    /**
     * Show push availability, the user's devices (newest first, no endpoints or keys) and one row per reminder type.
     */
    public function edit(Request $request, PushSetup $push, ReminderRegistry $registry, ReminderPreferences $preferences): Response
    {
        $user = $request->user();
        $choices = $preferences->resolve($user);

        return Inertia::render('settings/Notifications', [
            'push' => ['available' => $push->available(), 'publicKey' => $push->publicKey()],
            'devices' => $user->pushSubscriptions()->latest()->latest('id')->get()
                ->map(fn ($device) => PushDeviceData::fromSubscription($device, $user))->all(),
            'reminders' => array_map(fn ($source) => new ReminderPreferenceData(
                $source->type(),
                $source->label(),
                $source->description(),
                $source->kind()->value,
                $choices[$source->type()]->enabled,
                $choices[$source->type()]->time,
            ), $registry->all()),
            'timezone' => $user->timezone,
            'quietHours' => QuietHoursData::fromUser($user),
            'nudgeWindowMinutes' => (int) config('reminders.nudge_window_minutes'),
        ]);
    }

    /**
     * Save the reminder choices.
     * Refused: 422 on validation (missing flag, a nudge time that is not on the quarter hour).
     */
    public function update(UpdateReminderPreferencesRequest $request, ReminderPreferences $preferences): RedirectResponse
    {
        $preferences->save($request->user(), $request->choices());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reminders saved.')]);

        return redirect()->route('notifications.edit');
    }
}
