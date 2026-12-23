<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { edit as editBody } from '@/actions/App/Modules/Profile/Http/Controllers/BodyProfileController';
import { Button } from '@/components/ui/button';
import { formatGrams, formatKcal } from '@/lib/nutrition';
import type { DayProgress } from '@/types/nutrition';
import NutrientIcon from '@/components/nutrition/NutrientIcon.vue';

/**
 * A day's food against the targets: a kcal ring (drawn up to 100 %) with "970 kcal left" / "300 kcal over" in
 * text, and a bar per macro ("28.5 / 140 g"). Without targets: what was eaten and a link to set them up. `compact`
 * is the smaller version for the Today card.
 */
const props = withDefaults(
    defineProps<{ day: DayProgress; compact?: boolean }>(),
    { compact: false },
);

const page = usePage();
const locale = computed(() => page.props.locale as string);

const RADIUS = 42;
const CIRCUMFERENCE = 2 * Math.PI * RADIUS;

const kcal = (value: number) => formatKcal(value, locale.value);

const ringLabel = computed(() =>
    props.day.targets
        ? trans(':eaten of :target kcal', {
              eaten: kcal(props.day.eaten.kcal),
              target: kcal(props.day.targets.kcal),
          })
        : '',
);

// The ring fills up to the target and stops there; how far over is said in text.
const ringDash = computed(() => {
    const share = Math.min(100, Math.max(0, props.day.kcalPercent ?? 0)) / 100;

    return `${share * CIRCUMFERENCE} ${CIRCUMFERENCE}`;
});

const over = computed(() => (props.day.remaining?.kcal ?? 0) < 0);

const status = computed(() => {
    const remaining = props.day.remaining?.kcal ?? 0;

    return over.value
        ? trans(':kcal kcal over', { kcal: kcal(-remaining) })
        : trans(':kcal kcal left', { kcal: kcal(remaining) });
});

const macros = computed(() => {
    const { eaten, targets } = props.day;

    return [
        // Each macro has its own bar colour (theme tokens, >= 3:1 on the track and the card) and its icon; the label
        // beside it still names it, so neither colour nor shape is the only cue.
        {
            label: 'Protein',
            nutrient: 'protein' as const,
            eaten: eaten.proteinG,
            target: targets?.proteinG,
            color: 'bg-macro-protein',
        },
        {
            label: 'Carbs',
            nutrient: 'carbs' as const,
            eaten: eaten.carbsG,
            target: targets?.carbsG,
            color: 'bg-macro-carbs',
        },
        {
            label: 'Fat',
            nutrient: 'fat' as const,
            eaten: eaten.fatG,
            target: targets?.fatG,
            color: 'bg-macro-fat',
        },
    ].map((macro) => ({
        ...macro,
        width:
            macro.target === undefined
                ? 0
                : macro.target > 0
                  ? Math.min(100, (macro.eaten / macro.target) * 100)
                  : macro.eaten > 0
                    ? 100
                    : 0,
    }));
});
</script>

<template>
    <div
        v-if="day.targets"
        :class="['flex items-center', compact ? 'gap-3' : 'gap-4']"
    >
        <svg
            role="img"
            :aria-label="ringLabel"
            viewBox="0 0 100 100"
            :class="['shrink-0', compact ? 'size-20' : 'size-28']"
            data-kcal-ring
        >
            <circle
                cx="50"
                cy="50"
                :r="RADIUS"
                fill="none"
                stroke-width="10"
                class="stroke-muted"
            />
            <circle
                cx="50"
                cy="50"
                :r="RADIUS"
                fill="none"
                stroke-width="10"
                stroke-linecap="round"
                transform="rotate(-90 50 50)"
                :stroke-dasharray="ringDash"
                :class="[
                    'motion-safe:transition-[stroke-dasharray] motion-safe:duration-500',
                    over ? 'stroke-destructive-text' : 'stroke-progress',
                ]"
            />
            <text
                x="50"
                y="50"
                text-anchor="middle"
                class="fill-foreground font-semibold"
                font-size="22"
            >
                {{ kcal(day.eaten.kcal) }}
            </text>
            <text
                x="50"
                y="66"
                text-anchor="middle"
                class="fill-muted-foreground"
                font-size="12"
            >
                kcal
            </text>
        </svg>

        <div class="min-w-0 flex-1 space-y-3">
            <div>
                <p
                    :class="[
                        'font-semibold',
                        compact ? 'text-base' : 'text-lg',
                        over && 'text-destructive-text',
                    ]"
                    data-kcal-status
                >
                    {{ status }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{
                        $t('Target: :kcal kcal', {
                            kcal: kcal(day.targets.kcal),
                        })
                    }}
                </p>
            </div>
            <ul class="space-y-2">
                <li v-for="macro in macros" :key="macro.label">
                    <div
                        class="flex items-baseline justify-between gap-2 text-sm"
                    >
                        <span class="inline-flex items-center gap-1.5"
                            ><NutrientIcon :nutrient="macro.nutrient" />{{
                                $t(macro.label)
                            }}</span
                        >
                        <span class="text-muted-foreground tabular-nums"
                            >{{ formatGrams(macro.eaten, locale) }} /
                            {{ formatGrams(macro.target ?? 0, locale) }} g</span
                        >
                    </div>
                    <div
                        aria-hidden="true"
                        class="mt-1 h-1.5 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            :class="[
                                'h-full rounded-full motion-safe:transition-[width] motion-safe:duration-500',
                                macro.color,
                            ]"
                            :style="{ width: `${macro.width}%` }"
                            data-macro-bar
                        />
                    </div>
                </li>
            </ul>
        </div>
    </div>

    <div v-else class="grid gap-3">
        <div>
            <p class="text-sm text-muted-foreground">{{ $t('Eaten') }}</p>
            <p :class="['font-semibold', compact ? 'text-2xl' : 'text-3xl']">
                {{ kcal(day.eaten.kcal) }}
                <span class="text-base font-normal text-muted-foreground"
                    >kcal</span
                >
            </p>
        </div>
        <ul class="grid grid-cols-3 gap-2">
            <li
                v-for="macro in macros"
                :key="macro.label"
                class="rounded-xl border p-2"
            >
                <span
                    class="flex items-center gap-1.5 text-sm text-muted-foreground"
                    ><NutrientIcon :nutrient="macro.nutrient" />{{
                        $t(macro.label)
                    }}</span
                >
                <span class="font-semibold tabular-nums"
                    >{{ formatGrams(macro.eaten, locale) }} g</span
                >
            </li>
        </ul>
        <div>
            <Button as-child variant="outline" class="h-11">
                <Link :href="editBody()" prefetch>{{
                    $t('Set up your targets')
                }}</Link>
            </Button>
        </div>
    </div>
</template>
