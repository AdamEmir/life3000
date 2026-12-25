<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck } from '@lucide/vue';
import { computed } from 'vue';
import { formatNutrient, nutrientRows } from '@/lib/nutrition';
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

const rows = computed(() => {
    const { addedSugarG, fibreG, sodiumMg } = props.averages;
    const knownDays = {
        'added-sugar': props.averages.addedSugarDays,
        fibre: props.averages.fibreDays,
        sodium: props.averages.sodiumDays,
    };

    return nutrientRows({ addedSugarG, fibreG, sodiumMg }, props.limits).map(
        (row) => ({ ...row, knownDays: knownDays[row.key] }),
    );
});

const amount = (unit: 'g' | 'mg', value: number) =>
    formatNutrient(unit, value, locale.value);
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
                    >{{ amount(row.unit, row.value) }} /
                    {{ amount(row.unit, row.target) }} {{ row.unit }}</span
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
                            row.barBad ? 'bg-destructive-text' : 'bg-progress',
                        ]"
                        :style="{ width: `${row.width}%` }"
                    />
                </div>
                <p
                    :class="[
                        'mt-1 flex items-center gap-1 text-sm',
                        row.barBad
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
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        $tChoice(
                            '{1} Known on :known of :count logged day|[2,*] Known on :known of :count logged days',
                            loggedDays,
                            { known: String(row.knownDays) },
                        )
                    }}
                </p>
                <p
                    v-if="row.key === 'sodium'"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    {{
                        $t('Days over the sodium limit: :over of :count', {
                            over: String(averages.sodiumDaysOver),
                            count: String(averages.sodiumDays),
                        })
                    }}
                </p>
            </template>
        </li>
    </ul>
</template>
