<?php

namespace App\Modules\Reminders\Services;

use App\Models\User;
use App\Modules\Reminders\Contracts\ReminderSource;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Reminders\Notifications\InboxNotification;
use App\Modules\Reminders\Notifications\ReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Traits\Localizable;
use LogicException;
use Throwable;

/**
 * Finds what is due for every active user and delivers each reminder once: events go to the in-app list (the bell)
 * and, when the user has a device and web push is set up, to push; nudges are push only.
 *
 * Send-once: claiming the log rows, writing the bell row and queueing the push share one transaction, and the
 * database queue writes its job on the same connection with after_commit off, so a crash between them rolls all back.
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
     * Deliver every reminder due at this moment.
     *
     * A failing user or source is reported and skipped; a bad reminders.sources list is not caught, so it fails the
     * run once (the command exits non-zero) instead of once per user.
     *
     * @return int Number of reminders delivered (bell and/or push)
     *
     * @throws LogicException when config('reminders.sources') is invalid
     */
    public function run(CarbonImmutable $now): int
    {
        $sources = $this->registry->all();
        $delivered = 0;

        User::query()
            ->whereNull('disabled_at')
            ->withExists('pushSubscriptions')
            ->with('reminderPreferences')
            ->chunkById(100, function (Collection $users) use ($sources, $now, &$delivered) {
                foreach ($users as $user) {
                    try {
                        $this->runFor($user, $sources, $now, $delivered);
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $delivered;
    }

    /**
     * Deliver the user's due reminders, in the user's time zone and language. Each source is isolated: one that throws
     * (its transaction already rolled back) is reported and the next source still runs.
     *
     * @param  list<ReminderSource>  $sources
     * @param  int  $delivered  Running count of delivered reminders, increased in place
     */
    private function runFor(User $user, array $sources, CarbonImmutable $now, int &$delivered): void
    {
        $local = $now->setTimezone($user->timezone);
        $window = ReminderWindow::forUser($user);
        $canPush = $this->push->available() && $user->push_subscriptions_exists;

        $this->withLocale($user->preferredLocale() ?? config('app.locale'), function () use ($user, $sources, $local, $window, $canPush, &$delivered) {
            $choices = $this->preferences->resolve($user);

            foreach ($sources as $source) {
                $kind = $source->kind();
                $choice = $choices[$source->type()];

                // Nudges are push only, so without push there is nothing to deliver.
                if ($kind === ReminderKind::Nudge && ! $canPush) {
                    continue;
                }

                if (! $choice->enabled || ! $window->isOpen($kind, $local, $choice->time)) {
                    continue;
                }

                try {
                    $due = $source->due($user, $local);

                    if ($due !== [] && $this->send($user, $source, $due, $canPush)) {
                        $delivered++;
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });
    }

    /**
     * Claim the reminders and deliver one notification for those this run won (a summary when there are several):
     * events into the bell, then the push when the user can get one.
     *
     * @param  non-empty-list<Reminder>  $due
     * @return bool Whether something was delivered
     */
    private function send(User $user, ReminderSource $source, array $due, bool $canPush): bool
    {
        return DB::transaction(function () use ($user, $source, $due, $canPush) {
            $claimed = array_values(array_filter(
                $due,
                fn (Reminder $reminder) => $this->log->claim($user, $source->type(), $reminder->subject, $reminder->dueKey),
            ));

            if ($claimed === []) {
                return false;
            }

            $reminder = count($claimed) === 1 ? $claimed[0] : $source->summary($claimed);

            if ($source->kind() === ReminderKind::Event) {
                $user->notifyNow(new InboxNotification($source->type(), $reminder));
            }

            if ($canPush) {
                $user->notify(new ReminderNotification($source->type(), $reminder, $source->kind()->ttl()));
            }

            return true;
        });
    }
}
