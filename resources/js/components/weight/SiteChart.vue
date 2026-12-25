<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Minus, TrendingDown, TrendingUp } from '@lucide/vue';
import {
    CategoryScale,
    Chart as ChartJS,
    Filler,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import type { ChartData, ChartOptions } from 'chart.js';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Line } from 'vue-chartjs';
import { cssColor, withAlpha } from '@/lib/chartColors';
import { spreadTicks } from '@/lib/chartTicks';
import { formatCm, formatDate } from '@/lib/format';
import { cmChange, siteLabel } from '@/lib/measurements';
import type { SiteSummary } from '@/types/weight';

ChartJS.register(
    CategoryScale,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
    Filler,
);

/**
 * One site over the range: its latest value and change, then a line chart. With fewer than 4 points a chart says
 * nothing, so only the stat line shows.
 */
const props = defineProps<{ summary: SiteSummary }>();

const MIN_POINTS_FOR_CHART = 4;
// Room each x-axis date label needs: "30 Sep" / "30 Ogo" is about 40 px wide in the default 12 px font.
const MIN_TICK_GAP_PX = 56;

const page = usePage();
const locale = computed(() => page.props.locale as string);

const name = computed(() => trans(siteLabel(props.summary.site)));
const showChart = computed(
    () => props.summary.points.length >= MIN_POINTS_FOR_CHART,
);
const first = computed(() => props.summary.points[0]);
const last = computed(
    () => props.summary.points[props.summary.points.length - 1],
);

const ChangeIcon = computed(() => {
    const change = props.summary.changeCm;

    if (change === null || change === 0) {
        return Minus;
    }

    return change > 0 ? TrendingUp : TrendingDown;
});

const summaryText = computed(() =>
    trans(':site went from :first to :last cm in this range.', {
        site: name.value,
        first: formatCm(first.value.cm, locale.value),
        last: formatCm(last.value.cm, locale.value),
    }),
);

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

function dayNumber(ymd: string): number {
    const [year, month, day] = ymd.split('-').map(Number);

    return Date.UTC(year, month - 1, day) / 86_400_000;
}

function dateFromDay(day: number): string {
    return new Date(day * 86_400_000).toISOString().slice(0, 10);
}

const chartData = computed<ChartData<'line'>>(() => {
    void themeTick.value;
    const line = cssColor('--progress');

    return {
        datasets: [
            {
                label: name.value,
                data: props.summary.points.map((p) => ({
                    x: dayNumber(p.date),
                    y: p.cm,
                })),
                borderColor: line,
                backgroundColor: withAlpha(line, 0.15),
                fill: 'origin',
                borderWidth: 2,
                pointRadius: 2.5,
                pointHoverRadius: 5,
                tension: 0.2,
            },
        ],
    };
});

const chartOptions = computed<ChartOptions<'line'>>(() => {
    void themeTick.value;
    const text = cssColor('--muted-foreground');

    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        interaction: { mode: 'nearest', intersect: false },
        scales: {
            x: {
                type: 'linear',
                bounds: 'data',
                grid: { display: false },
                border: { display: false },
                afterBuildTicks: (axis) => {
                    if (axis.width <= 0 || axis.max <= axis.min) {
                        return;
                    }

                    const minGap =
                        (MIN_TICK_GAP_PX * (axis.max - axis.min)) / axis.width;
                    const kept = spreadTicks(
                        axis.ticks.map((tick) => tick.value),
                        minGap,
                    );
                    axis.ticks = axis.ticks.filter((tick) =>
                        kept.includes(tick.value),
                    );
                },
                ticks: {
                    color: text,
                    maxTicksLimit: 3,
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
                // The axis fits the data (it does not start at zero), so the area fill reaches the axis floor.
                grid: { color: cssColor('--border') },
                border: { display: false },
                ticks: { color: text, maxTicksLimit: 4 },
            },
        },
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    title: (items) =>
                        formatDate(
                            dateFromDay(Number(items[0].parsed.x)),
                            locale.value,
                        ),
                    label: (item) =>
                        `${formatCm(Number(item.parsed.y), locale.value)} cm`,
                },
            },
        },
    };
});
</script>

<template>
    <section
        class="min-w-0 rounded-2xl border bg-card p-4"
        :data-site="summary.site"
    >
        <div class="flex items-center justify-between gap-2">
            <h3 class="font-medium">{{ name }}</h3>
            <p
                class="inline-flex items-center gap-1.5 text-sm text-muted-foreground"
            >
                <component :is="ChangeIcon" class="size-4" aria-hidden="true" />
                <span class="sr-only">{{ $t('Change in range') }}:</span>
                {{ cmChange(summary.changeCm, locale) }}
            </p>
        </div>

        <p class="mt-1 text-xl font-semibold">
            {{
                $t(':value cm on :date', {
                    value: formatCm(summary.latestCm, locale),
                    date: formatDate(summary.latestOn, locale),
                })
            }}
        </p>

        <template v-if="showChart">
            <div class="relative mt-3 h-40">
                <Line
                    :data="chartData"
                    :options="chartOptions"
                    role="img"
                    :aria-label="summaryText"
                />
            </div>

            <table class="sr-only">
                <caption>
                    {{ $t(':site data points', { site: name }) }}
                </caption>
                <thead>
                    <tr>
                        <th scope="col">{{ $t('Date') }}</th>
                        <th scope="col">{{ name }} (cm)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="point in summary.points" :key="point.date">
                        <th scope="row">
                            {{ formatDate(point.date, locale) }}
                        </th>
                        <td>{{ formatCm(point.cm, locale) }}</td>
                    </tr>
                </tbody>
            </table>
        </template>
    </section>
</template>
