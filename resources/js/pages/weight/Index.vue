<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { useIntersectionObserver } from '@vueuse/core';
import { computed, nextTick, onMounted, ref, useTemplateRef } from 'vue';
import { index } from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import ThumbZoneAction from '@/components/motion/ThumbZoneAction.vue';
import BodyTabs from '@/components/weight/BodyTabs.vue';
import GoalEstimateLine from '@/components/weight/GoalEstimateLine.vue';
import WeightChart from '@/components/weight/WeightChart.vue';
import WeightEntryForm from '@/components/weight/WeightEntryForm.vue';
import WeightHistory from '@/components/weight/WeightHistory.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { pulse } from '@/composables/usePulse';
import { useReducedMotion } from '@/composables/useReducedMotion';
import { formatDate, formatKg } from '@/lib/format';
import type {
    GoalEstimate,
    LatestWeight,
    Paginated,
    WeightEntry,
    WeightPoint,
    WeightRange,
} from '@/types/weight';

const props = defineProps<{
    entries: Paginated<WeightEntry>;
    series: WeightPoint[];
    range: WeightRange;
    latest: LatestWeight | null;
    change: number | null;
    today: string;
    goalKg: number | null;
    goalEstimate: GoalEstimate;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Body', href: index() }],
    },
});

const page = usePage();
const locale = computed(() => page.props.locale as string);

const ranges: { value: WeightRange; label: string }[] = [
    { value: '1m', label: '1M' },
    { value: '3m', label: '3M' },
    { value: '1y', label: '1Y' },
    { value: 'all', label: 'All' },
];

const changeText = computed(() => {
    if (props.change === null) {
        return '–';
    }

    const sign = props.change > 0 ? '+' : '';

    return `${sign}${formatKg(props.change, locale.value)} kg`;
});

const reducedMotion = useReducedMotion();
const logCard = useTemplateRef('logCard');
const latestCard = useTemplateRef<HTMLElement>('latestCard');

// The thumb-zone "Log weight" only shows while the log form is scrolled out of view: one primary action at a time.
const logFormVisible = ref(true);
useIntersectionObserver(logCard, ([entry]) => {
    logFormVisible.value = entry?.isIntersecting ?? true;
});

/** Bring the log form into view and put the cursor in the weight field. */
function focusLogForm() {
    document.getElementById('log-weight')?.scrollIntoView({
        behavior: reducedMotion.value ? 'auto' : 'smooth',
        block: 'start',
    });
    document.getElementById('new-weight')?.focus({ preventScroll: true });
}

// Today's "Log weight" links here with #log-weight: land in the weight field.
onMounted(() => {
    if (window.location.hash === '#log-weight') {
        focusLogForm();
    }
});

// The range links show a skeleton over the chart while the new range loads.
const rangeLoading = ref(false);

/** Pulse to confirm: the saved row and, when it is the newest entry, the Latest card. */
async function onSaved(measuredOn: string) {
    await nextTick();
    pulse(document.querySelector(`[data-entry-date="${measuredOn}"]`));
    pulseLatest(measuredOn);
}

function pulseLatest(measuredOn: string) {
    if (props.latest?.date === measuredOn) {
        pulse(latestCard.value);
    }
}
</script>

<template>
    <Head :title="$t('Weight')" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <h1 class="text-2xl font-semibold">{{ $t('Body') }}</h1>
        <BodyTabs />

        <Card id="log-weight" ref="logCard" class="scroll-mt-4">
            <CardHeader>
                <CardTitle>{{ $t('Log weight') }}</CardTitle>
            </CardHeader>
            <CardContent>
                <WeightEntryForm
                    :today="today"
                    :latest-kg="latest?.weightKg ?? null"
                    id-prefix="new"
                    @saved="onSaved"
                />
            </CardContent>
        </Card>

        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <div
                ref="latestCard"
                class="relative rounded-2xl border bg-card p-3 [view-transition-name:latest-weight]"
                data-latest-card
            >
                <dt class="text-sm text-muted-foreground">
                    {{ $t('Latest') }}
                </dt>
                <dd class="text-xl font-semibold">
                    {{
                        latest ? `${formatKg(latest.weightKg, locale)} kg` : '–'
                    }}
                </dd>
                <dd v-if="latest" class="text-sm text-muted-foreground">
                    {{ formatDate(latest.date, locale) }}
                </dd>
            </div>
            <div class="rounded-2xl border bg-card p-3">
                <dt class="text-sm text-muted-foreground">
                    {{ $t('Change in range') }}
                </dt>
                <dd class="text-xl font-semibold">{{ changeText }}</dd>
            </div>
            <div v-if="goalKg !== null" class="rounded-2xl border bg-card p-3">
                <dt class="text-sm text-muted-foreground">{{ $t('Goal') }}</dt>
                <dd class="text-xl font-semibold">
                    {{ formatKg(goalKg, locale) }} kg
                </dd>
            </div>
        </dl>
        <GoalEstimateLine :estimate="goalEstimate" show-set-goal />

        <section aria-labelledby="weight-trend-title" class="space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h2 id="weight-trend-title" class="text-lg font-semibold">
                    {{ $t('Trend') }}
                </h2>

                <nav
                    :aria-label="$t('Chart range')"
                    class="flex rounded-lg border p-0.5"
                >
                    <Link
                        v-for="item in ranges"
                        :key="item.value"
                        :href="index({ query: { range: item.value } })"
                        preserve-scroll
                        prefetch
                        :aria-current="
                            item.value === range ? 'true' : undefined
                        "
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md px-3 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background aria-[current=true]:bg-primary aria-[current=true]:text-primary-foreground dark:aria-[current=true]:ring-1 dark:aria-[current=true]:ring-ring dark:aria-[current=true]:ring-inset"
                        @start="rangeLoading = true"
                        @finish="rangeLoading = false"
                    >
                        {{ $t(item.label) }}
                    </Link>
                </nav>
            </div>

            <WeightChart
                :series="series"
                :goal-kg="goalKg"
                :loading="rangeLoading"
            />
        </section>

        <WeightHistory
            :entries="entries"
            :today="today"
            :latest-kg="latest?.weightKg ?? null"
            @saved="pulseLatest"
        />

        <ThumbZoneAction :visible="!logFormVisible">
            <Button
                class="h-12 w-full rounded-xl text-base"
                @click="focusLogForm"
            >
                {{ $t('Log weight') }}
            </Button>
        </ThumbZoneAction>
    </div>
</template>
