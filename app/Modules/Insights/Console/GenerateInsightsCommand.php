<?php

namespace App\Modules\Insights\Console;

use App\Models\User;
use App\Modules\Insights\Enums\InsightClaim;
use App\Modules\Insights\Services\InsightContext;
use App\Modules\Insights\Services\WeeklyInsights;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Queues the weekly insights due now; scheduled hourly. With --user --now it writes one user's last complete week at
 * once, for local testing. Prints only counts and dates, never names or emails.
 */
class GenerateInsightsCommand extends Command
{
    protected $signature = 'insights:generate
        {--user= : Only this user id}
        {--now : With --user, write the last complete week now}';

    protected $description = 'Queue the weekly AI insights that are due now';

    /**
     * Run the generation once. Exits 0 without an AI provider (nothing to page about); 1 for --now without --user or
     * an unknown user.
     */
    public function handle(WeeklyInsights $insights, InsightContext $context): int
    {
        if (! $insights->available()) {
            $this->warn('No LLM provider configured. Nothing generated.');

            return self::SUCCESS;
        }

        $userId = $this->option('user');
        $now = CarbonImmutable::now();

        if ($userId === null) {
            if ($this->option('now')) {
                $this->error('--now needs --user=<id>.');

                return self::FAILURE;
            }

            $this->info("Queued {$insights->generateDue($now)} weekly insights.");

            return self::SUCCESS;
        }

        $user = ctype_digit((string) $userId) ? User::query()->find((int) $userId) : null;

        if ($user === null) {
            $this->error('No user with that id.');

            return self::FAILURE;
        }

        if (! $this->option('now')) {
            $this->info("Queued {$insights->generateDue($now, $user->id)} weekly insights.");

            return self::SUCCESS;
        }

        $week = $insights->lastCompleteWeek($now->setTimezone($user->timezone));
        $date = $week->toDateString();

        $this->info(match ($insights->claim($user, $week)) {
            InsightClaim::Queued => "Queued the insight for the week of {$date}.",
            InsightClaim::Exists => "An insight for the week of {$date} already exists.",
            InsightClaim::TooFewDays => sprintf(
                'Not enough logs for the week of %s: logged on %d of 7 days (needs %d).',
                $date,
                $context->loggedDays($user, $week, $week->addDays(6)),
                (int) config('insights.min_logged_days'),
            ),
        });

        return self::SUCCESS;
    }
}
