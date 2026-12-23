<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\AiCallData;
use App\Modules\Admin\Data\AiTaskUsageData;
use App\Modules\Admin\Data\AiUsageData;
use App\Modules\Llm\Models\LlmRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Summarises the LLM call log (llm_requests) for the admin AI usage page.
 */
class AiUsage
{
    public const PERIODS = ['24h', '7d', '30d'];

    /** A call longer than this (ms) counts as "over the limit". */
    public const SLOW_MS = 60000;

    /** Task value => translation key of its label. */
    private const TASKS = [
        'meal_text' => 'Meal (typed)',
        'meal_photo' => 'Meal (photo)',
        'refine_meal' => 'Fix with AI',
        'service_receipt' => 'Receipt',
        'weekly_insight' => 'Weekly insight',
        'chat' => 'Chat',
    ];

    /**
     * Build the usage report. An unknown period means 7d.
     */
    public function forPeriod(string $period, CarbonImmutable $now): AiUsageData
    {
        $period = in_array($period, self::PERIODS, true) ? $period : '7d';
        $since = match ($period) {
            '24h' => $now->subDay(),
            '30d' => $now->subDays(30),
            default => $now->subDays(7),
        };

        $inPeriod = fn () => LlmRequest::query()->where('created_at', '>=', $since)->where('created_at', '<=', $now);

        $stats = $inPeriod()
            ->selectRaw('task, status, count(*) as calls, coalesce(sum(tokens_out), 0) as sum_out, count(tokens_out) as n_out')
            ->groupBy('task', 'status')
            ->toBase()
            ->get();

        $percentiles = $inPeriod()
            ->selectRaw('task, percentile_cont(0.5) within group (order by ms) as median, percentile_cont(0.9) within group (order by ms) as p90')
            ->groupBy('task')
            ->toBase()
            ->get()
            ->keyBy('task');

        $tasks = [];

        foreach (self::TASKS as $task => $label) {
            $rows = $stats->where('task', $task);
            $calls = (int) $rows->sum('calls');
            $failures = [];

            foreach ($rows->where('status', '!=', 'ok') as $row) {
                $failures[$row->status] = (int) $row->calls;
            }

            // Calls without tokens_out (e.g. failures) are left out of the average.
            $tokenCalls = (int) $rows->sum('n_out');
            $tokenSum = (int) $rows->sum('sum_out');
            $p = $percentiles->get($task);

            $tasks[] = new AiTaskUsageData(
                task: $task,
                label: $label,
                calls: $calls,
                ok: (int) $rows->where('status', 'ok')->sum('calls'),
                failures: $failures,
                medianMs: $p === null ? null : (int) round((float) $p->median),
                p90Ms: $p === null ? null : (int) round((float) $p->p90),
                avgTokensOut: $tokenCalls === 0 ? null : (int) round($tokenSum / $tokenCalls),
            );
        }

        $recent = array_values(array_map(fn (LlmRequest $r) => new AiCallData(
            at: $r->created_at->toIso8601String(),
            task: $r->task,
            model: $r->model,
            ms: $r->ms,
            tokensIn: $r->tokens_in,
            tokensOut: $r->tokens_out,
            status: $r->status,
            userId: $r->user_id,
        ), LlmRequest::query()->latest('created_at')->latest('id')->limit(50)->get()->all()));

        return new AiUsageData(
            period: $period,
            tasks: $tasks,
            perDay: $this->perDay($since, $now, $inPeriod),
            overLimit: $inPeriod()->where('ms', '>', self::SLOW_MS)->count(),
            recent: $recent,
        );
    }

    /**
     * Ok and failed calls per calendar day (app time zone), with zero days filled in.
     *
     * @return list<array{date: string, ok: int, failed: int}>
     */
    private function perDay(CarbonImmutable $since, CarbonImmutable $now, \Closure $inPeriod): array
    {
        // created_at::date buckets in the database time zone, which matches $now only while the app time zone is UTC.
        $counts = $inPeriod()
            ->selectRaw("created_at::date as day, count(*) filter (where status = 'ok') as ok, count(*) filter (where status <> 'ok') as failed")
            ->groupBy(DB::raw('created_at::date'))
            ->toBase()
            ->get()
            ->keyBy(fn ($r) => (string) $r->day);

        $days = [];

        for ($day = $since->startOfDay(); $day <= $now; $day = $day->addDay()) {
            $key = $day->toDateString();
            $row = $counts->get($key);
            $days[] = ['date' => $key, 'ok' => (int) ($row->ok ?? 0), 'failed' => (int) ($row->failed ?? 0)];
        }

        return $days;
    }
}
