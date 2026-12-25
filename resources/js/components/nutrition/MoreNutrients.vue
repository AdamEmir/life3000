<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronDown, CircleAlert, CircleCheck } from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import {
    formatNutrient,
    missingNutrientLabel,
    nutrientRows,
} from '@/lib/nutrition';
import type { NutrientLimits, NutritionTotals } from '@/types/nutrition';

/**
 * The extra nutrients of a day (sugar, added sugar, fibre, sodium) in a closed-by-default disclosure. Added sugar
 * and sodium have a daily limit, fibre a goal; each says so in words as well as the bar. A nutrient no food of the
 * day knows reads "Not known", never 0.
 */
const props = defineProps<{ eaten: NutritionTotals; limits: NutrientLimits }>();

const page = usePage();
const locale = computed(() => page.props.locale as string);
const open = ref(false);
const panelId = `more-nutrients-${useId()}`;

const partial = computed(
    () =>
        props.eaten.extrasKnown > 0 &&
        props.eaten.extrasKnown < props.eaten.foodCount,
);

const rows = computed(() => [
    {
        key: 'sugar',
        label: 'Total sugar',
        value: props.eaten.sugarG,
        unit: 'g' as const,
        target: null,
        bad: false,
        status: null,
        width: 0,
        barBad: false,
    },
    ...nutrientRows(props.eaten, props.limits),
]);

const amount = (unit: 'g' | 'mg', value: number) =>
    formatNutrient(unit, value, locale.value);
</script>

<template>
    <div class="border-t pt-3">
        <button
            type="button"
            class="flex h-11 w-full items-center justify-between gap-2 rounded-md text-left text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :aria-expanded="open"
            :aria-controls="panelId"
            @click="open = !open"
        >
            {{ $t('More nutrients') }}
            <ChevronDown
                aria-hidden="true"
                :class="[
                    'size-4 shrink-0 motion-safe:transition-transform',
                    open && 'rotate-180',
                ]"
            />
        </button>

        <div v-show="open" :id="panelId" class="min-w-0 space-y-3 pt-2">
            <p v-if="partial" class="text-sm text-muted-foreground">
                {{
                    $t('Based on :known of :count foods', {
                        known: String(eaten.extrasKnown),
                        count: String(eaten.foodCount),
                    })
                }}
            </p>
            <ul class="space-y-3">
                <li v-for="row in rows" :key="row.key" data-nutrient-row>
                    <div
                        class="flex items-baseline justify-between gap-2 text-sm"
                    >
                        <span>{{ $t(row.label) }}</span>
                        <span
                            v-if="row.value === null"
                            class="text-right text-muted-foreground"
                            >{{
                                $t(missingNutrientLabel(eaten.foodCount))
                            }}</span
                        >
                        <span v-else class="text-muted-foreground tabular-nums"
                            >{{ amount(row.unit, row.value)
                            }}<template v-if="row.target !== null">
                                / {{ amount(row.unit, row.target) }}</template
                            >
                            {{ row.unit }}</span
                        >
                    </div>
                    <template v-if="row.target !== null && row.value !== null">
                        <div
                            aria-hidden="true"
                            class="mt-1 h-1.5 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                :class="[
                                    'h-full rounded-full motion-safe:transition-[width] motion-safe:duration-500',
                                    row.barBad
                                        ? 'bg-destructive-text'
                                        : 'bg-progress',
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
                    </template>
                </li>
            </ul>
            <p class="text-sm text-muted-foreground">
                {{ $t('Based on WHO advice for adults.') }}
            </p>
        </div>
    </div>
</template>
