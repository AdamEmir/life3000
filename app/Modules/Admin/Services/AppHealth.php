<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\AppHealthData;
use App\Modules\Admin\Data\FailedJobData;
use App\Modules\Admin\Data\PushFailureData;
use App\Modules\Reminders\Models\PushFailure;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reads the queue, failed jobs, push failures and scheduler heartbeats for the admin health page.
 */
class AppHealth
{
    /** Scheduled command => its interval in minutes. */
    public const SCHEDULE = [
        'reminders:dispatch' => 15,
        'insights:generate' => 60,
        'model:prune' => 1440,
    ];

    /** Cache key holding the ISO 8601 time of a command's last successful run (set in routes/console.php). */
    public static function cacheKey(string $command): string
    {
        return "admin:schedule:{$command}";
    }

    /**
     * Build the health snapshot as of $now.
     */
    public function snapshot(CarbonImmutable $now): AppHealthData
    {
        $waiting = DB::table('jobs')->whereNull('reserved_at');
        $oldest = (clone $waiting)->orderBy('available_at')->value('available_at');

        $failed = array_values(DB::table('failed_jobs')->orderByDesc('failed_at')->limit(20)
            ->get(['uuid', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(fn (object $row): FailedJobData => new FailedJobData(
                $row->uuid,
                $this->jobName($row->payload),
                $row->queue,
                CarbonImmutable::parse($row->failed_at)->toIso8601String(),
                Str::limit(strtok((string) $row->exception, "\n") ?: '', 200, ''),
            ))->all());

        return new AppHealthData(
            queueWaiting: (clone $waiting)->count(),
            oldestWaitingSeconds: $oldest === null ? null : max(0, $now->getTimestamp() - (int) $oldest),
            failedJobs: DB::table('failed_jobs')->count(),
            failed: $failed,
            pushFailures24h: PushFailure::query()->where('created_at', '>=', $now->subDay())->count(),
            pushFailures7d: PushFailure::query()->where('created_at', '>=', $now->subDays(7))->count(),
            pushRecent: array_values(PushFailure::query()->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get()
                ->map(fn (PushFailure $f): PushFailureData => new PushFailureData(
                    $f->created_at?->toIso8601String() ?? '',
                    $f->host,
                    $f->status,
                    $f->expired,
                    $f->reason,
                ))->all()),
            schedule: $this->schedule($now),
        );
    }

    /**
     * @return list<array{command: string, lastRunAt: ?string, late: bool}>
     */
    private function schedule(CarbonImmutable $now): array
    {
        $rows = [];

        foreach (self::SCHEDULE as $command => $minutes) {
            $stored = Cache::get(self::cacheKey($command));
            $last = is_string($stored) ? CarbonImmutable::parse($stored) : null;

            $rows[] = [
                'command' => $command,
                'lastRunAt' => $last?->toIso8601String(),
                'late' => $last === null || $last->lt($now->subMinutes($minutes * 2)),
            ];
        }

        return $rows;
    }

    /**
     * The job's display name from its payload (never anything else from it).
     */
    private function jobName(string $payload): string
    {
        $name = json_decode($payload, true)['displayName'] ?? null;

        return is_string($name) ? $name : '-';
    }
}
