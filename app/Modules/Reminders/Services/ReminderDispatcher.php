<?php

namespace App\Modules\Reminders\Services;

use App\Models\User;
use App\Modules\Reminders\Contracts\ReminderSource;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Notifications\ReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * Finds what is due for every user with a push device and queues each reminder once.
 *
 * Send-once: claiming the log rows and queueing the notification share one transaction, and the database queue
 * writes its job on the same connection with after_commit off, so a crash between them rolls both back.
 */
class ReminderDispatcher
{
    use Localizable;

    public function __construct(
        private readonly PushSetup $push,
        private readonly ReminderRegistry $registry,
        private readonly ReminderPreferences $preferences,
        private readonly ReminderLog $log,
    ) {}

    /**
     * Queue every reminder due at this moment.
     *
     * @return int Number of notifications queued (0 when web push is not configured)
     */
    public function run(CarbonImmutable $now): int
    {
        if (! $this->push->available()) {
            return 0;
        }

        $window = ReminderWindow::fromConfig();
        $queued = 0;

        User::query()
            ->whereHas('pushSubscriptions')
            ->with('reminderPreferences')
            ->chunkById(100, function (Collection $users) use ($now, $window, &$queued) {
                foreach ($users as $user) {
                    try {
                        $this->runFor($user, $now, $window, $queued);
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $queued;
    }

    /**
     * Queue the user's due reminders, in the user's time zone and language.
     *
     * @param  int  $queued  Running count of queued notifications, increased in place
     */
    private function runFor(User $user, CarbonImmutable $now, ReminderWindow $window, int &$queued): void
    {
        $local = $now->setTimezone($user->timezone);

        $this->withLocale($user->preferredLocale() ?? config('app.locale'), function () use ($user, $local, $window, &$queued) {
            $choices = $this->preferences->resolve($user);

            foreach ($this->registry->all() as $source) {
                $choice = $choices[$source->type()];

                if (! $choice->enabled || ! $window->isOpen($source->kind(), $local, $choice->time)) {
                    continue;
                }

                $due = $source->due($user, $local);

                if ($due !== [] && $this->send($user, $source, $due)) {
                    $queued++;
                }
            }
        });
    }

    /**
     * Claim the reminders and queue one notification for those this run won (a summary when there are several).
     *
     * @param  non-empty-list<Reminder>  $due
     * @return bool Whether a notification was queued
     */
    private function send(User $user, ReminderSource $source, array $due): bool
    {
        return DB::transaction(function () use ($user, $source, $due) {
            $claimed = array_values(array_filter(
                $due,
                fn (Reminder $reminder) => $this->log->claim($user, $source->type(), $reminder->subject, $reminder->dueKey),
            ));

            if ($claimed === []) {
                return false;
            }

            $reminder = count($claimed) === 1 ? $claimed[0] : $source->summary($claimed);

            $user->notify(new ReminderNotification($source->type(), $reminder, $source->kind()->ttl()));

            return true;
        });
    }
}
