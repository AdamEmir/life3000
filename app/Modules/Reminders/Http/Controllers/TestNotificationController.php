<?php

namespace App\Modules\Reminders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Notifications\ReminderNotification;
use App\Modules\Reminders\Services\PushSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Sends a test push to the user's devices.
 */
class TestNotificationController extends Controller
{
    /**
     * Send the test notification.
     * Refused: 404 when push is not set up; 422 (errors.test) with no device, or after too many tests in the window.
     */
    public function __invoke(Request $request, PushSetup $push): RedirectResponse
    {
        abort_unless($push->available(), 404);

        $user = $request->user();

        if (! $user->pushSubscriptions()->exists()) {
            throw ValidationException::withMessages(['test' => __('Turn on notifications on a device first.')]);
        }

        $key = "push-test:{$user->id}";
        $limit = (array) config('reminders.test_limit');

        if (! RateLimiter::attempt($key, (int) $limit['attempts'], fn () => true, (int) $limit['decay_seconds'])) {
            throw ValidationException::withMessages(['test' => __("You've sent several test notifications. Try again in :minutes min.", [
                'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60),
            ])]);
        }

        $user->notify(new ReminderNotification('test', new Reminder(
            'test',
            '',
            __('Notifications are working'),
            __('This is how Life3000 reminders will look on your devices.'),
            route('notifications.edit', absolute: false),
        ), (int) config('reminders.ttl.test')));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Test notification sent. It should arrive within a minute.')]);

        return back();
    }
}
