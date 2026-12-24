<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { trans as t } from 'laravel-vue-i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useConfirm } from '@/composables/useConfirm';
import { forget, retry } from '@/routes/admin/health';

type FailedJob = {
    uuid: string;
    job: string;
    queue: string;
    failedAt: string;
    error: string;
};

type PushFailure = {
    at: string;
    host: string | null;
    status: number | null;
    expired: boolean;
    reason: string;
};

type ScheduleRow = {
    command: string;
    lastRunAt: string | null;
    late: boolean;
};

defineProps<{
    health: {
        queueWaiting: number;
        oldestWaitingSeconds: number | null;
        failedJobs: number;
        failed: FailedJob[];
        pushFailures24h: number;
        pushFailures7d: number;
        pushRecent: PushFailure[];
        schedule: ScheduleRow[];
    };
}>();

const { confirm } = useConfirm();

function when(iso: string | null): string {
    return iso === null ? t('Never') : new Date(iso).toLocaleString();
}

function age(seconds: number | null): string {
    if (seconds === null) {
        return '-';
    }

    if (seconds < 60) {
        return t(':count s', { count: String(seconds) });
    }

    return t(':count min', { count: String(Math.floor(seconds / 60)) });
}

function retryJob(job: FailedJob) {
    router.post(retry.url({ uuid: job.uuid }), {}, { preserveScroll: true });
}

async function deleteJob(job: FailedJob) {
    const ok = await confirm({
        title: t('Delete this failed job?'),
        text: t('It is removed from the failed list and will not run again.'),
        confirmText: t('Delete'),
        cancelText: t('Cancel'),
        danger: true,
    });

    if (ok) {
        router.delete(forget.url({ uuid: job.uuid }), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="$t('App health')" />

    <h1 class="sr-only">{{ $t('App health') }}</h1>

    <div class="space-y-10">
        <section class="space-y-4" aria-labelledby="health-queue">
            <h2 id="health-queue" class="text-base font-medium">
                {{ $t('Queue') }}
            </h2>

            <dl class="grid grid-cols-2 gap-4 sm:max-w-md">
                <div class="rounded-xl border p-4">
                    <dt class="text-sm text-muted-foreground">
                        {{ $t('Waiting jobs') }}
                    </dt>
                    <dd class="text-2xl font-semibold">
                        {{ health.queueWaiting }}
                    </dd>
                </div>
                <div class="rounded-xl border p-4">
                    <dt class="text-sm text-muted-foreground">
                        {{ $t('Oldest waiting') }}
                    </dt>
                    <dd class="text-2xl font-semibold">
                        {{ age(health.oldestWaitingSeconds) }}
                    </dd>
                </div>
            </dl>
        </section>

        <section class="space-y-4" aria-labelledby="health-failed">
            <h2 id="health-failed" class="text-base font-medium">
                {{ $t('Failed jobs') }}
            </h2>

            <p class="text-sm" role="status">
                {{
                    $tChoice(
                        ':count failed job|:count failed jobs',
                        health.failedJobs,
                        { count: String(health.failedJobs) },
                    )
                }}
            </p>

            <p
                v-if="health.failed.length === 0"
                class="rounded-xl border border-dashed p-8 text-center text-muted-foreground"
            >
                {{ $t('No failed jobs') }}
            </p>

            <Table v-else>
                <TableCaption class="sr-only">
                    {{ $t('Failed jobs') }}
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">{{ $t('Job') }}</TableHead>
                        <TableHead scope="col">{{ $t('Queue') }}</TableHead>
                        <TableHead scope="col">{{ $t('When') }}</TableHead>
                        <TableHead scope="col">{{ $t('Error') }}</TableHead>
                        <TableHead scope="col">{{ $t('Actions') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="job in health.failed" :key="job.uuid">
                        <TableHead scope="row">{{ job.job }}</TableHead>
                        <TableCell>{{ job.queue }}</TableCell>
                        <TableCell>
                            <time :datetime="job.failedAt">{{
                                when(job.failedAt)
                            }}</time>
                        </TableCell>
                        <TableCell
                            class="max-w-xs break-words whitespace-normal"
                        >
                            {{ job.error }}
                        </TableCell>
                        <TableCell>
                            <div class="flex flex-wrap gap-2">
                                <Button
                                    variant="outline"
                                    class="min-h-11"
                                    :aria-label="
                                        $t('Retry :job', { job: job.job })
                                    "
                                    @click="retryJob(job)"
                                >
                                    {{ $t('Retry') }}
                                </Button>
                                <Button
                                    variant="destructive"
                                    class="min-h-11"
                                    :aria-label="
                                        $t('Delete :job', { job: job.job })
                                    "
                                    @click="deleteJob(job)"
                                >
                                    {{ $t('Delete') }}
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </section>

        <section class="space-y-4" aria-labelledby="health-push">
            <h2 id="health-push" class="text-base font-medium">
                {{ $t('Push failures') }}
            </h2>

            <p class="text-sm" role="status">
                {{
                    $t(':day in the last 24 hours, :week in the last 7 days', {
                        day: String(health.pushFailures24h),
                        week: String(health.pushFailures7d),
                    })
                }}
            </p>

            <p
                v-if="health.pushRecent.length === 0"
                class="rounded-xl border border-dashed p-8 text-center text-muted-foreground"
            >
                {{ $t('No push failures') }}
            </p>

            <Table v-else>
                <TableCaption class="sr-only">
                    {{ $t('Push failures') }}
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">{{ $t('When') }}</TableHead>
                        <TableHead scope="col">{{ $t('Host') }}</TableHead>
                        <TableHead scope="col">{{ $t('Status') }}</TableHead>
                        <TableHead scope="col">{{ $t('Expired') }}</TableHead>
                        <TableHead scope="col">{{ $t('Reason') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="(f, i) in health.pushRecent" :key="i">
                        <TableHead scope="row">
                            <time :datetime="f.at">{{ when(f.at) }}</time>
                        </TableHead>
                        <TableCell>{{ f.host ?? '-' }}</TableCell>
                        <TableCell>{{ f.status ?? '-' }}</TableCell>
                        <TableCell>
                            {{ f.expired ? $t('Yes') : $t('No') }}
                        </TableCell>
                        <TableCell
                            class="max-w-xs break-words whitespace-normal"
                        >
                            {{ f.reason }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </section>

        <section class="space-y-4" aria-labelledby="health-schedule">
            <h2 id="health-schedule" class="text-base font-medium">
                {{ $t('Scheduler') }}
            </h2>

            <Table>
                <TableCaption class="sr-only">
                    {{ $t('Scheduler') }}
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">{{ $t('Command') }}</TableHead>
                        <TableHead scope="col">{{ $t('Last run') }}</TableHead>
                        <TableHead scope="col">{{ $t('Status') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="row in health.schedule" :key="row.command">
                        <TableHead scope="row">
                            <code>{{ row.command }}</code>
                        </TableHead>
                        <TableCell>
                            <time
                                v-if="row.lastRunAt"
                                :datetime="row.lastRunAt"
                                >{{ when(row.lastRunAt) }}</time
                            >
                            <span v-else>{{ $t('Never') }}</span>
                        </TableCell>
                        <TableCell>
                            <Badge
                                :variant="row.late ? 'outline' : 'secondary'"
                                :class="row.late ? 'text-destructive-text' : ''"
                            >
                                {{ row.late ? $t('Late') : $t('On time') }}
                            </Badge>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </section>
    </div>
</template>
