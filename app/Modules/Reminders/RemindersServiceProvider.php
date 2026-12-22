<?php

namespace App\Modules\Reminders;

use App\Models\User;
use App\Modules\Reminders\Listeners\LogPushFailure;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use NotificationChannels\WebPush\Events\NotificationFailed;

/**
 * Logs failed pushes and removes a deleted account's devices.
 */
class RemindersServiceProvider extends ServiceProvider
{
    /**
     * Listen for push failures; delete a deleted user's devices (the morph table has no foreign key).
     */
    public function boot(): void
    {
        Event::listen(NotificationFailed::class, LogPushFailure::class);

        User::deleted(fn (User $user) => $user->pushSubscriptions()->delete());
    }
}
