<?php

namespace App\Modules\Reminders;

use App\Models\User;
use App\Modules\Reminders\Console\DispatchRemindersCommand;
use App\Modules\Reminders\Listeners\LogPushFailure;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use NotificationChannels\WebPush\Events\NotificationFailed;

/**
 * Logs failed pushes, removes a deleted account's devices and registers reminders:dispatch.
 */
class RemindersServiceProvider extends ServiceProvider
{
    /**
     * Listen for push failures; delete a deleted user's devices (the morph table has no foreign key); register the
     * dispatch command in the console.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([DispatchRemindersCommand::class]);
        }

        Event::listen(NotificationFailed::class, LogPushFailure::class);

        User::deleted(fn (User $user) => $user->pushSubscriptions()->delete());
    }
}
