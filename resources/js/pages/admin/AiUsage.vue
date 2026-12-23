<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AiUsageChart from '@/components/admin/AiUsageChart.vue';
import type { AiDay } from '@/components/admin/AiUsageChart.vue';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { index } from '@/routes/admin/ai';

type TaskUsage = {
    task: string;
    label: string;
    calls: number;
    ok: number;
    failures: Record<string, number>;
    medianMs: number | null;
    p90Ms: number | null;
    avgTokensOut: number | null;
};

type Call = {
    at: string;
    task: string;
    model: string;
    ms: number;
    tokensIn: number | null;
    tokensOut: number | null;
    status: string;
    userId: number | null;
};

defineProps<{
    period: string;
    usage: {
        period: string;
        tasks: TaskUsage[];
        perDay: AiDay[];
        overLimit: number;
        recent: Call[];
    };
}>();

const periods = [
    { id: '24h', label: '24 hours' },
    { id: '7d', label: '7 days' },
    { id: '30d', label: '30 days' },
];

const labels: Record<string, string> = {
    meal_text: 'Meal (typed)',
    meal_photo: 'Meal (photo)',
    refine_meal: 'Fix with AI',
    service_receipt: 'Receipt',
    weekly_insight: 'Weekly insight',
    chat: 'Chat',
};

function seconds(ms: number | null): string {
    return ms === null ? '-' : `${(ms / 1000).toFixed(1)} s`;
}

function value(n: number | null): string {
    return n === null ? '-' : String(n);
}

function failureList(failures: Record<string, number>): string {
    const entries = Object.entries(failures);

    return entries.length === 0
        ? '-'
        : entries.map(([status, n]) => `${status}: ${n}`).join(', ');
}

function when(iso: string): string {
    return new Date(iso).toLocaleString();
}
</script>

<template>
    <Head :title="$t('AI usage')" />

    <h1 class="sr-only">{{ $t('AI usage') }}</h1>

    <div class="space-y-10">
        <nav :aria-label="$t('Period')" class="flex flex-wrap gap-2">
            <Link
                v-for="p in periods"
                :key="p.id"
                :href="index({ query: { period: p.id } })"
                :aria-current="p.id === period ? 'page' : undefined"
                preserve-scroll
                :class="[
                    'inline-flex h-11 min-w-11 items-center justify-center rounded-md border px-4 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background',
                    p.id === period
                        ? 'bg-primary text-primary-foreground'
                        : 'hover:bg-muted',
                ]"
            >
                {{ $t(p.label) }}
            </Link>
        </nav>

        <section class="space-y-4" aria-labelledby="usage-tasks">
            <h2 id="usage-tasks" class="text-base font-medium">
                {{ $t('Calls per task') }}
            </h2>

            <Table>
                <TableCaption class="sr-only">
                    {{ $t('Calls per task') }}
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">{{ $t('Task') }}</TableHead>
                        <TableHead scope="col" class="text-right">
                            {{ $t('Calls') }}
                        </TableHead>
                        <TableHead scope="col" class="text-right">
                            {{ $t('Succeeded') }}
                        </TableHead>
                        <TableHead scope="col">{{ $t('Failed') }}</TableHead>
                        <TableHead scope="col" class="text-right">
                            {{ $t('Median') }}
                        </TableHead>
                        <TableHead scope="col" class="text-right">
                            {{ $t('Slowest 10%') }}
                        </TableHead>
                        <TableHead scope="col" class="text-right">
                            {{ $t('Avg reply tokens') }}
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="t in usage.tasks" :key="t.task">
                        <TableHead scope="row">{{ $t(t.label) }}</TableHead>
                        <TableCell class="text-right">{{ t.calls }}</TableCell>
                        <TableCell class="text-right">{{ t.ok }}</TableCell>
                        <TableCell>{{ failureList(t.failures) }}</TableCell>
                        <TableCell class="text-right">
                            {{ seconds(t.medianMs) }}
                        </TableCell>
                        <TableCell class="text-right">
                            {{ seconds(t.p90Ms) }}
                        </TableCell>
                        <TableCell class="text-right">
                            {{ value(t.avgTokensOut) }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <p class="text-sm">
                {{
                    $t('Over 60 s: :count calls', {
                        count: String(usage.overLimit),
                    })
                }}
            </p>
        </section>

        <section class="space-y-4" aria-labelledby="usage-chart">
            <h2 id="usage-chart" class="text-base font-medium">
                {{ $t('AI calls per day (UTC)') }}
            </h2>

            <AiUsageChart :days="usage.perDay" />
        </section>

        <section class="space-y-4" aria-labelledby="usage-recent">
            <h2 id="usage-recent" class="text-base font-medium">
                {{ $t('Last 50 calls') }}
            </h2>

            <p
                v-if="usage.recent.length === 0"
                class="rounded-xl border border-dashed p-8 text-center text-muted-foreground"
            >
                {{ $t('No AI calls yet') }}
            </p>

            <Table v-else>
                <TableCaption class="sr-only">
                    {{ $t('Last 50 calls') }}
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">{{ $t('When') }}</TableHead>
                        <TableHead scope="col">{{ $t('Task') }}</TableHead>
                        <TableHead scope="col">{{ $t('Model') }}</TableHead>
                        <TableHead scope="col" class="text-right">
                            {{ $t('Duration') }}
                        </TableHead>
                        <TableHead scope="col" class="text-right">
                            {{ $t('Tokens in') }}
                        </TableHead>
                        <TableHead scope="col" class="text-right">
                            {{ $t('Tokens out') }}
                        </TableHead>
                        <TableHead scope="col">{{ $t('Status') }}</TableHead>
                        <TableHead scope="col">{{ $t('User') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="(c, i) in usage.recent" :key="i">
                        <TableCell>
                            <time :datetime="c.at">{{ when(c.at) }}</time>
                        </TableCell>
                        <TableCell>{{
                            $t(labels[c.task] ?? c.task)
                        }}</TableCell>
                        <TableCell>{{ c.model }}</TableCell>
                        <TableCell class="text-right">
                            {{ seconds(c.ms) }}
                        </TableCell>
                        <TableCell class="text-right">
                            {{ value(c.tokensIn) }}
                        </TableCell>
                        <TableCell class="text-right">
                            {{ value(c.tokensOut) }}
                        </TableCell>
                        <TableCell>
                            <Badge
                                :variant="
                                    c.status === 'ok' ? 'secondary' : 'outline'
                                "
                                :class="
                                    c.status === 'ok'
                                        ? ''
                                        : 'text-destructive-text'
                                "
                            >
                                {{ c.status }}
                            </Badge>
                        </TableCell>
                        <TableCell>{{ value(c.userId) }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </section>
    </div>
</template>
