<?php

namespace App\Modules\Reminders\Console;

use App\Modules\Reminders\Services\PushSetup;
use App\Modules\Reminders\Services\ReminderDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Queues the reminders due now; scheduled every 15 minutes. Prints only a count, never names, emails or endpoints.
 */
class DispatchRemindersCommand extends Command
{
    protected $signature = 'reminders:dispatch';

    protected $description = 'Queue the web push reminders that are due now';

    /**
     * Run the dispatcher once. Always succeeds, so a missing VAPID key does not page anyone.
     */
    public function handle(PushSetup $push, ReminderDispatcher $dispatcher): int
    {
        if (! $push->available()) {
            $this->warn('Web push is not configured (VAPID keys missing). Nothing sent.');

            return self::SUCCESS;
        }

        $this->info("Queued {$dispatcher->run(CarbonImmutable::now())} reminder notifications.");

        return self::SUCCESS;
    }
}
