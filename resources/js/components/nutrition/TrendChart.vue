<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    CategoryScale,
    Chart as ChartJS,
    Filler,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import type { ChartData, ChartOptions, Plugin } from 'chart.js';
import { trans, transChoice } from 'laravel-vue-i18n';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import { Line } from 'vue-chartjs';
import { Skeleton } from '@/components/ui/skeleton';
import { spreadTicks } from '@/lib/chartTicks';
import { formatDate } from '@/lib/format';
import { loggedAverage } from '@/lib/foodTrends';
import { easeOut, MOTION_MS, prefersReducedMotion } from '@/lib/motion';
import { formatGrams, formatKcal } from '@/lib/nutrition';
import type { TrendPoint } from '@/types/nutrition';

ChartJS.register(
    CategoryScale,
    LinearScale,
    LineElement,
    PointElement,
    Filler,
    Tooltip,
    Legend,
);

/**
 * A daily series as an area line. A day without food is a gap in the line (never 0). The target is a dashed line
 * with a text label; the chart has an aria-label summary and an sr-only table of every day.
 */
const props = defineProps<{
    points: TrendPoint[];
    target: number | null;
    unit: 'kcal' | 'g';
    /** Already translated name of the series ("Calories"). */
    label: string;
    /** A visit for new data is in flight: a skeleton replaces the chart. */
    loading?: boolean;
}>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

const themeTick = ref(0);
let observer: MutationObserver | null = null;

onMounted(() => {
    observer = new MutationObserver(() => themeTick.value++);
    observer.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['class'],
    });
});

onBeforeUnmount(() => {
    observer?.disconnect();
    cancelAnimationFrame(reveal.frame);
});

const chartRef = useTemplateRef<{ chart: ChartJS<'line'> | null }>('chart');
const revealState = ref<'pending' | 'running' | 'done'>('pending');
const drawn = ref(false);
// progress 1 = fully drawn; only startReveal() lowers it, so a chart is never left invisible.
const reveal = { progress: 1, frame: 0, clipped: false };

const revealPlugin: Plugin<'line'> = {
    id: 'lifeReveal',
    beforeDatasetsDraw(chart) {
        reveal.clipped = reveal.progress < 1;

        if (!reveal.clipped) {
            return;
        }

        const { left, top, width, height } = chart.chartArea;
        chart.ctx.save();
        chart.ctx.beginPath();
        chart.ctx.rect(
            left - 6,
            top - 6,
            (width + 12) * reveal.progress,
            height + 12,
        );
        chart.ctx.clip();
    },
    afterDatasetsDraw(chart) {
        if (reveal.clipped) {
            chart.ctx.restore();
            reveal.clipped = false;
        }
    },
    afterRender() {
        drawn.value = true;

        if (reveal.progress >= 1 && revealState.value !== 'running') {
            revealState.value = 'done';
        }
    },
};
const plugins = [revealPlugin];

/** Widen the clip mask left to right; reduced motion draws the chart at once. */
function startReveal() {
    cancelAnimationFrame(reveal.frame);

    if (prefersReducedMotion()) {
        reveal.progress = 1;
        revealState.value = 'pending';
        chartRef.value?.chart?.draw();

        return;
    }

    reveal.progress = 0;
    revealState.value = 'running';
    chartRef.value?.chart?.draw();
    const start = performance.now();

    const tick = (now: number) => {
        const t = Math.min(1, (now - start) / MOTION_MS.reveal);
        reveal.progress = easeOut(t);
        chartRef.value?.chart?.draw();

        if (t < 1) {
            reveal.frame = requestAnimationFrame(tick);
        } else {
            revealState.value = 'done';
        }
    };

    reveal.frame = requestAnimationFrame(tick);
}

onMounted(startReveal);

// A range change that keeps this component (same chart, new points) reveals the new line again.
watch(
    () => props.points,
    async () => {
        await nextTick();
        startReveal();
    },
);

// Room each x-axis date label needs: "30 Sep" / "30 Ogo" is about 40 px wide.
const MIN_TICK_GAP_PX = 56;
/** Area fill opacity: at most 20 % so the line stays the mark. */
const FILL_PERCENT = 15;

function cssColor(name: string): string {
    return getComputedStyle(document.documentElement)
        .getPropertyValue(name)
        .trim();
}

/** The colour at the fill opacity; colour-mix keeps non-hex theme colours (oklch, hsl) working. */
function faded(color: string): string {
    return `color-mix(in srgb, ${color} ${FILL_PERCENT}%, transparent)`;
}

function dayNumber(ymd: string): number {
    const [year, month, day] = ymd.split('-').map(Number);

    return Date.UTC(year, month - 1, day) / 86_400_000;
}

function dateFromDay(day: number): string {
    return new Date(day * 86_400_000).toISOString().slice(0, 10);
}

const amount = (value: number) =>
    props.unit === 'kcal'
        ? formatKcal(value, locale.value)
        : formatGrams(value, locale.value);

const targetText = computed(() =>
    props.target === null
        ? null
        : trans('Target :value :unit', {
              value: amount(props.target),
              unit: props.unit,
          }),
);

const stats = computed(() => loggedAverage(props.points));

const summary = computed(() => {
    const { average, days } = stats.value;
    const base = transChoice(
        '{1} :label over the last :days days: average :average :unit on :count logged day|[2,*] :label over the last :days days: average :average :unit on :count logged days',
        days,
        {
            label: props.label,
            days: String(props.points.length),
            average: average === null ? '–' : amount(average),
            unit: props.unit,
            count: String(days),
        },
    );

    return props.target === null
        ? `${base}.`
        : `${base}${trans('; target :value :unit', {
              value: amount(props.target),
              unit: props.unit,
          })}.`;
});

const chartData = computed<ChartData<'line'>>(() => {
    void themeTick.value;
    const primary = cssColor('--progress');
    const targetColor = cssColor('--chart-2');
    const first = dayNumber(props.points[0].date);
    const last = dayNumber(props.points[props.points.length - 1].date);

    const datasets: ChartData<'line'>['datasets'] = [
        {
            label: props.label,
            data: props.points.map((p) => ({
                x: dayNumber(p.date),
                y: p.value,
            })),
            borderColor: primary,
            backgroundColor: faded(primary),
            pointBackgroundColor: primary,
            borderWidth: 2,
            pointRadius: 2.5,
            pointHoverRadius: 5,
            // A day without food breaks the line instead of dropping to 0.
            spanGaps: false,
            fill: 'origin',
            order: 1,
        },
    ];

    if (props.target !== null && targetText.value !== null) {
        datasets.push({
            label: targetText.value,
            data: [
                { x: first, y: props.target },
                { x: last, y: props.target },
            ],
            borderColor: targetColor,
            backgroundColor: targetColor,
            borderDash: [6, 4],
            borderWidth: 2,
            pointRadius: 0,
            pointHoverRadius: 0,
            fill: false,
            order: 2,
        });
    }

    return { datasets };
});

const chartOptions = computed<ChartOptions<'line'>>(() => {
    void themeTick.value;
    const text = cssColor('--muted-foreground');
    const grid = cssColor('--border');
    const firstDay = dayNumber(props.points[0].date);
    const lastDay = dayNumber(props.points[props.points.length - 1].date);

    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        interaction: { mode: 'nearest', intersect: false },
        scales: {
            x: {
                type: 'linear',
                min: firstDay,
                max: lastDay,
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
                    maxTicksLimit: 4,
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
                beginAtZero: true,
                grid: { color: grid },
                border: { display: false },
                ticks: { color: text, maxTicksLimit: 5 },
            },
        },
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    color: text,
                    usePointStyle: true,
                    pointStyleWidth: 10,
                    boxHeight: 6,
                },
            },
            tooltip: {
                callbacks: {
                    title: (items) =>
                        formatDate(
                            dateFromDay(Number(items[0].parsed.x)),
                            locale.value,
                        ),
                    label: (item) =>
                        `${item.dataset.label}: ${amount(Number(item.parsed.y))} ${props.unit}`,
                },
            },
        },
    };
});
</script>

<template>
    <div :aria-busy="loading ? 'true' : undefined">
        <div class="relative h-56 sm:h-72" :data-reveal="revealState">
            <Line
                ref="chart"
                :data="chartData"
                :options="chartOptions"
                :plugins="plugins"
                role="img"
                :aria-label="summary"
            />
            <div
                v-if="loading || !drawn"
                class="motion-delayed-in absolute inset-0 bg-background"
                data-chart-skeleton
                aria-hidden="true"
            >
                <Skeleton class="size-full rounded-xl" />
            </div>
        </div>

        <table class="sr-only">
            <caption>
                {{ $t(':label by day', { label }) }}
            </caption>
            <thead>
                <tr>
                    <th scope="col">{{ $t('Date') }}</th>
                    <th scope="col">{{ label }} ({{ unit }})</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="point in points" :key="point.date">
                    <th scope="row">
                        {{ formatDate(point.date, locale) }}
                    </th>
                    <td>
                        {{
                            point.value === null
                                ? $t('Not logged')
                                : amount(point.value)
                        }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
