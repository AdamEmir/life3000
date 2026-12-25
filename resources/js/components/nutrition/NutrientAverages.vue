<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck } from '@lucide/vue';
import { computed } from 'vue';
import { formatGrams, formatKcal } from '@/lib/nutrition';
import type { NutrientLimits, TrendAverages } from '@/types/nutrition';

/**
 * Average added sugar, fibre and sodium per logged day against the daily limits, worded like the Food page's
 * "More nutrients". Each is averaged over the logged days that know it, and says how many those are.
 */
const props = defineProps<{
    averages: TrendAverages;
    limits: NutrientLimits;
    loggedDays: number;
}>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

type Row = {
    key: string;
    label: string;
    value: number | null;
    unit: 'g' | 'mg';
    target: number;
    knownDays: number;
    /** Over a limit, or under a goal: the bad side. */
    bad: boolean;
    status: string | null;
};

const rows = computed<Row[]>(() => {
    const { addedSugarG, fibreG, sodiumMg } = props.averages;
    const { addedSugarMaxG, fibreMinG, sodiumMaxMg } = props.limits;

    return [
        {
            key: 'added-sugar',
            label: 'Added sugar',
            value: addedSugarG,
            unit: 'g',
            target: addedSugarMaxG,
            knownDays: props.averages.addedSugarDays,
            bad: (addedSugarG ?? 0) > addedSugarMaxG,
            status:
                addedSugarG === null
                    ? null
                    : addedSugarG > addedSugarMaxG
                      ? 'Over the limit'
                      : 'Under the limit',
        },
        {
            key: 'fibre',
            label: 'Fibre',
            value: fibreG,
            unit: 'g',
            target: fibreMinG,
            knownDays: props.averages.fibreDays,
            bad: fibreG !== null && fibreG < fibreMinG,
            status:
                fibreG === null
                    ? null
                    : fibreG >= fibreMinG
                      ? 'Goal met'
                      : 'Below the goal',
        },
        {
            key: 'sodium',
            label: 'Sodium',
            value: sodiumMg,
            unit: 'mg',
            target: sodiumMaxMg,
            knownDays: props.averages.sodiumDays,
            bad: (sodiumMg ?? 0) > sodiumMaxMg,
            status:
                sodiumMg === null
                    ? null
                    : sodiumMg > sodiumMaxMg
                      ? 'Over the limit'
                      : 'Under the limit',
        },
    ];
});

const amount = (row: Row, value: number) =>
    row.unit === 'mg'
        ? formatKcal(value, locale.value)
        : formatGrams(value, locale.value);

const width = (row: Row) =>
    row.value === null ? 0 : Math.min(100, (row.value / row.target) * 100);

// Only a limit turns red when full; a full fibre bar is the good one.
const barBad = (row: Row) => row.bad && row.key !== 'fibre';
</script>

<template>
    <ul class="space-y-4">
        <li v-for="row in rows" :key="row.key" data-nutrient-average>
            <div class="flex items-baseline justify-between gap-2 text-sm">
                <span>{{ $t(row.label) }}</span>
                <span
                    v-if="row.value === null"
                    class="text-right text-muted-foreground"
                    >{{ $t('Not known on any logged day') }}</span
                >
                <span v-else class="text-muted-foreground tabular-nums"
                    >{{ amount(row, row.value) }} /
                    {{ amount(row, row.target) }} {{ row.unit }}</span
                >
            </div>
            <template v-if="row.value !== null">
                <div
                    aria-hidden="true"
                    class="mt-1 h-1.5 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        :class="[
                            'h-full rounded-full',
                            barBad(row) ? 'bg-destructive-text' : 'bg-progress',
                        ]"
                        :style="{ width: `${width(row)}%` }"
                    />
                </div>
                <p
                    :class="[
                        'mt-1 flex items-center gap-1 text-sm',
                        barBad(row)
                            ? 'text-destructive-text'
                            : 'text-muted-foreground',
                    ]"
                >
                    <component
                        :is="row.bad ? CircleAlert : CircleCheck"
                        aria-hidden="true"
                        class="size-4 shrink-0"
                    />{{ $t(row.status ?? '') }}
                </p>
            </template>
            <p
                v-if="row.value !== null"
                class="mt-1 text-sm text-muted-foreground"
            >
                {{
                    $t('Known on :known of :count logged days', {
                        known: String(row.knownDays),
                        count: String(loggedDays),
                    })
                }}
            </p>
            <p
                v-if="row.key === 'sodium' && row.value !== null"
                class="mt-1 text-sm text-muted-foreground"
            >
                {{
                    $t('Days over the sodium limit: :over of :count', {
                        over: String(averages.sodiumDaysOver),
                        count: String(averages.sodiumDays),
                    })
                }}
            </p>
        </li>
    </ul>
</template>
