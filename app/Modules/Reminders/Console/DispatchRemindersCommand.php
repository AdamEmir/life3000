<?php

namespace App\Modules\Reminders\Console;

use App\Modules\Reminders\Services\PushSetup;
use App\Modules\Reminders\Services\ReminderDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Delivers the reminders due now (in-app list and web push); scheduled every 15 minutes. Prints only a count, never
 * names, emails or endpoints.
 */
class DispatchRemindersCommand extends Command
{
    protected $signature = 'reminders:dispatch';

    protected $description = 'Deliver the reminders that are due now (in-app list and web push)';

    /**
     * Run the dispatcher once. Without VAPID keys it warns and still fills the in-app list; an invalid
     * reminders.sources list throws, so the scheduled run fails loudly with a non-zero exit.
     */
    public function handle(PushSetup $push, ReminderDispatcher $dispatcher): int
    {
        if (! $push->available()) {
            $this->warn('Web push is not configured (VAPID keys missing). Reminders go to the in-app list only.');
        }

        $this->info("Sent {$dispatcher->run(CarbonImmutable::now())} reminder notifications.");

        return self::SUCCESS;
    }
}
