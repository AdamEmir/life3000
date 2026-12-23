<?php

namespace App\Modules\Reminders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reminders\Http\Requests\StorePushDeviceRequest;
use App\Modules\Reminders\Services\DeviceLabel;
use App\Modules\Reminders\Services\PushSetup;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Registers and removes the browsers that receive this account's push reminders.
 */
class PushDeviceController extends Controller
{
    /**
     * Register (or refresh) this browser as a device. An endpoint another account held moves to this account.
     * Refused: 404 when push is not set up; 422 on a bad endpoint (not https, host not a push service, too long),
     * bad keys or encoding, or when the account already has the maximum number of devices.
     */
    public function store(StorePushDeviceRequest $request, PushSetup $push): RedirectResponse
    {
        abort_unless($push->available(), 404);

        $user = $request->user();
        $data = $request->validated();
        $register = fn () => $user->updatePushSubscription(
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            $data['content_encoding'] ?? null,
        );

        try {
            $device = $register();
        } catch (UniqueConstraintViolationException) {
            // A double tap inserted the same endpoint between our lookup and insert; the retry finds it.
            $device = $register();
        }

        $device->setAttribute('device_label', DeviceLabel::fromUserAgent($request->userAgent()));
        $device->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notifications are on for this device.')]);

        return back();
    }

    /**
     * Remove one of the user's own devices.
     * Refused: 404 when the device is not this user's.
     */
    public function destroy(Request $request, int $subscription): RedirectResponse
    {
        $request->user()->pushSubscriptions()->findOrFail($subscription)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notifications are off for that device.')]);

        return back();
    }
}
