<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import type { ChartData, ChartOptions } from 'chart.js';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Line } from 'vue-chartjs';
import { formatDate, formatKg } from '@/lib/format';
import type { WeightPoint } from '@/types/weight';

ChartJS.register(
    CategoryScale,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
    Legend,
);

const props = defineProps<{
    series: WeightPoint[];
    goalKg?: number | null;
}>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

// Bumped whenever the <html> class list changes (light/dark/system), so the
// computed chart colours are read again from the CSS variables.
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

function dayNumber(ymd: string): number {
    const [year, month, day] = ymd.split('-').map(Number);

    return Date.UTC(year, month - 1, day) / 86_400_000;
}

function dateFromDay(day: number): string {
    return new Date(day * 86_400_000).toISOString().slice(0, 10);
}

const summary = computed(() => {
    const first = props.series[0];
    const last = props.series[props.series.length - 1];

    return trans('Weight from :start to :end: :first kg to :last kg', {
        start: formatDate(first.date, locale.value),
        end: formatDate(last.date, locale.value),
        first: formatKg(first.weightKg, locale.value),
        last: formatKg(last.weightKg, locale.value),
    });
});

const chartData = computed<ChartData<'line'>>(() => {
    // Read every render of the colours when the theme flips.
    void themeTick.value;
    const primary = cssColor('--primary');
    const muted = cssColor('--muted-foreground');
    const goal = cssColor('--chart-2');

    const first = dayNumber(props.series[0].date);
    const last = dayNumber(props.series[props.series.length - 1].date);

    const datasets: ChartData<'line'>['datasets'] = [
        {
            label: trans('Daily weight'),
            data: props.series.map((p) => ({
                x: dayNumber(p.date),
                y: p.weightKg,
            })),
            borderColor: muted,
            backgroundColor: muted,
            showLine: false,
            pointRadius: 3,
            pointHoverRadius: 5,
        },
        {
            label: trans('7-day average'),
            data: props.series.map((p) => ({
                x: dayNumber(p.date),
                y: p.average7d,
            })),
            borderColor: primary,
            backgroundColor: primary,
            borderWidth: 3,
            pointRadius: 0,
            pointHoverRadius: 4,
            tension: 0.25,
        },
    ];

    if (props.goalKg != null) {
        datasets.push({
            label: trans('Goal'),
            data: [
                { x: first, y: props.goalKg },
                { x: last, y: props.goalKg },
            ],
            borderColor: goal,
            backgroundColor: goal,
            borderDash: [6, 4],
            borderWidth: 2,
            pointRadius: 0,
            pointHoverRadius: 0,
        });
    }

    return { datasets };
});

const chartOptions = computed<ChartOptions<'line'>>(() => {
    void themeTick.value;
    const text = cssColor('--muted-foreground');
    const grid = cssColor('--border');
    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    const firstDay = dayNumber(props.series[0].date);
    const lastDay = dayNumber(props.series[props.series.length - 1].date);

    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: reducedMotion ? false : undefined,
        interaction: { mode: 'nearest', intersect: false },
        scales: {
            x: {
                type: 'linear',
                // Fit the axis to the data instead of "nice" round numbers, which
                // stretched a short range over months; a lone point gets +-3 days.
                bounds: 'data',
                ...(firstDay === lastDay
                    ? { min: firstDay - 3, max: lastDay + 3 }
                    : {}),
                grid: { color: grid },
                ticks: {
                    color: text,
                    maxTicksLimit: 5,
                    // Whole days only: precision 0 keeps the tick step at 1 day
                    // or more, and the guard drops any fractional tick, so a
                    // date label never repeats on a short span.
                    precision: 0,
                    callback: (value) =>
                        Number.isInteger(Number(value))
                            ? formatDate(
                                  dateFromDay(Number(value)),
                                  locale.value,
                                  { day: 'numeric', month: 'short' },
                              )
                            : '',
                },
            },
            y: {
                grid: { color: grid },
                ticks: { color: text },
                title: { display: true, text: 'kg', color: text },
            },
        },
        plugins: {
            legend: { position: 'bottom', labels: { color: text } },
            tooltip: {
                callbacks: {
                    title: (items) =>
                        formatDate(
                            dateFromDay(Number(items[0].parsed.x)),
                            locale.value,
                        ),
                    label: (item) =>
                        `${item.dataset.label}: ${formatKg(Number(item.parsed.y), locale.value)} kg`,
                },
            },
        },
    };
});
</script>

<template>
    <p
        v-if="series.length === 0"
        class="rounded-xl border border-dashed p-8 text-center text-muted-foreground"
    >
        {{ $t('No weight entries in this range yet') }}
    </p>

    <div v-else>
        <div class="h-64 sm:h-80">
            <Line
                :data="chartData"
                :options="chartOptions"
                role="img"
                :aria-label="summary"
            />
        </div>

        <table class="sr-only">
            <caption>
                {{ $t('Weight data points') }}
            </caption>
            <thead>
                <tr>
                    <th scope="col">{{ $t('Date') }}</th>
                    <th scope="col">{{ $t('Weight (kg)') }}</th>
                    <th scope="col">{{ $t('7-day average') }} (kg)</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="point in series" :key="point.date">
                    <th scope="row">{{ formatDate(point.date, locale) }}</th>
                    <td>{{ formatKg(point.weightKg, locale) }}</td>
                    <td>{{ formatKg(point.average7d, locale) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
