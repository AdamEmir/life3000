<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    Tooltip,
} from 'chart.js';
import type { ChartData, ChartOptions } from 'chart.js';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Bar } from 'vue-chartjs';
import { formatDate } from '@/lib/format';

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip, Legend);

export type AiDay = { date: string; ok: number; failed: number };

const props = defineProps<{ days: AiDay[] }>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

// Bumped when the <html> class list changes (light/dark), so the colours are read again from the CSS variables.
const themeTick = ref(0);
let observer: MutationObserver | null = null;

onMounted(() => {
    observer = new MutationObserver(() => themeTick.value++);
    observer.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['class'],
    });
});

onBeforeUnmount(() => observer?.disconnect());

function cssColor(name: string): string {
    return getComputedStyle(document.documentElement)
        .getPropertyValue(name)
        .trim();
}

const totalOk = computed(() => props.days.reduce((n, d) => n + d.ok, 0));
const totalFailed = computed(() =>
    props.days.reduce((n, d) => n + d.failed, 0),
);

const summary = computed(() =>
    trans('AI calls per day: :ok succeeded and :failed failed', {
        ok: String(totalOk.value),
        failed: String(totalFailed.value),
    }),
);

const chartData = computed<ChartData<'bar'>>(() => {
    void themeTick.value;

    return {
        labels: props.days.map((d) =>
            formatDate(d.date, locale.value, {
                day: 'numeric',
                month: 'short',
            }),
        ),
        datasets: [
            {
                label: trans('Succeeded'),
                data: props.days.map((d) => d.ok),
                backgroundColor: cssColor('--progress'),
            },
            {
                label: trans('Failed'),
                data: props.days.map((d) => d.failed),
                backgroundColor: cssColor('--destructive-text'),
            },
        ],
    };
});

const chartOptions = computed<ChartOptions<'bar'>>(() => {
    void themeTick.value;
    const text = cssColor('--muted-foreground');

    return {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            x: {
                stacked: true,
                grid: { display: false },
                ticks: { color: text, maxTicksLimit: 8 },
            },
            y: {
                stacked: true,
                grid: { color: cssColor('--border') },
                border: { display: false },
                ticks: { color: text, precision: 0, maxTicksLimit: 5 },
            },
        },
        plugins: {
            legend: {
                position: 'bottom',
                labels: { color: text, boxHeight: 8 },
            },
        },
    };
});
</script>

<template>
    <div>
        <div class="relative h-56 sm:h-64">
            <Bar
                :data="chartData"
                :options="chartOptions"
                role="img"
                :aria-label="summary"
            />
        </div>

        <table class="sr-only">
            <caption>
                {{ $t('AI calls per day (UTC)') }}
            </caption>
            <thead>
                <tr>
                    <th scope="col">{{ $t('Date') }}</th>
                    <th scope="col">{{ $t('Succeeded') }}</th>
                    <th scope="col">{{ $t('Failed') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="day in days" :key="day.date">
                    <th scope="row">{{ formatDate(day.date, locale) }}</th>
                    <td>{{ day.ok }}</td>
                    <td>{{ day.failed }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
