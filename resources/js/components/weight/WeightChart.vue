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
import type { ChartData, ChartOptions, Plugin } from 'chart.js';
import { trans } from 'laravel-vue-i18n';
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
import { formatDate, formatKg } from '@/lib/format';
import { easeOut, MOTION_MS, prefersReducedMotion } from '@/lib/motion';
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
    /** A visit for new data is in flight: a skeleton replaces the chart (it fades in late, so fast visits never
     * flash it). */
    loading?: boolean;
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

onBeforeUnmount(() => {
    observer?.disconnect();
    cancelAnimationFrame(reveal.frame);
});

// Reveal with a mask: the data lines are drawn through a clip rectangle that widens left -> right over ~500 ms
// (axes and legend stay put). Replaces chart.js's own grow-from-the-axis animation. Reduced motion: drawn at once.
const chartRef = useTemplateRef<{ chart: ChartJS<'line'> | null }>('chart');
// data-reveal: pending (nothing drawn yet) -> running (mask widening) -> done (fully drawn).
const revealState = ref<'pending' | 'running' | 'done'>('pending');
const drawn = ref(false);
// progress 1 = fully drawn. Only startReveal() lowers it, so a chart that appears without a reveal (or whose
// reveal is cancelled) is never left invisible.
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

onMounted(() => {
    if (props.series.length > 0) {
        startReveal();
    }
});

// A range change remounts the page (and this chart), so the mount reveal covers it. The one case that keeps this
// component is a first save on an empty chart (a preserveState visit): reveal the chart when data first appears.
watch(
    () => props.series.length > 0,
    async (hasData, hadData) => {
        if (hasData && !hadData) {
            await nextTick();
            startReveal();
        }
    },
);

// Room each x-axis date label needs: "30 Sep" / "30 Ogo" is about 40 px wide in the default 12 px font.
const MIN_TICK_GAP_PX = 56;

function cssColor(name: string): string {
    return getComputedStyle(document.documentElement)
        .getPropertyValue(name)
        .trim();
}

/** A #rrggbb colour at the given opacity (#rrggbbaa); any other colour is returned as it is. */
function withAlpha(color: string, alpha: number): string {
    if (!/^#[0-9a-f]{6}$/i.test(color)) {
        return color;
    }

    return `${color}${Math.round(alpha * 255)
        .toString(16)
        .padStart(2, '0')}`;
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
    // Each weigh-in is a dot, and the dots are joined into one line: the main mark. The 7-day average sits behind
    // it as a thin, faded line, a calmer view of the trend that doesn't pass through every dot.
    const primary = cssColor('--progress');
    const average = withAlpha(cssColor('--muted-foreground'), 0.6);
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
            borderColor: primary,
            backgroundColor: primary,
            borderWidth: 2,
            pointRadius: 2.5,
            pointHoverRadius: 5,
            // Drawn over the average line.
            order: 1,
        },
        {
            label: trans('7-day average'),
            data: props.series.map((p) => ({
                x: dayNumber(p.date),
                y: p.average7d,
            })),
            borderColor: average,
            backgroundColor: average,
            borderWidth: 1.5,
            pointRadius: 0,
            pointHoverRadius: 4,
            tension: 0.25,
            order: 2,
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
    const firstDay = dayNumber(props.series[0].date);
    const lastDay = dayNumber(props.series[props.series.length - 1].date);

    return {
        responsive: true,
        maintainAspectRatio: false,
        // The reveal plugin animates the first draw; data changes (a save) redraw at once.
        animation: false,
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
                // Only horizontal guide lines: no vertical grid and no axis lines, so the line stands out.
                grid: { display: false },
                border: { display: false },
                // Chart.js steps the ticks evenly from the first day and then adds the last day, so the tick
                // before it can land a few days away and the two labels overlap ("Dec 13Dec 22"). Drop any
                // inner tick closer than a label's width to its neighbour; the range's ends always stay.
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
            // No "kg" title: the page, the tooltips and the history already say kg.
            y: {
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

    <div v-else :aria-busy="loading ? 'true' : undefined">
        <div class="relative h-64 sm:h-80" :data-reveal="revealState">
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
