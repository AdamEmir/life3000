<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { formatGrams, formatKcal, MEAL_TYPE_LABELS } from '@/lib/nutrition';
import EstimateCard from '@/components/nutrition/EstimateCard.vue';
import NutrientIcon from '@/components/nutrition/NutrientIcon.vue';
import type { BackgroundEstimate, Meal, MealType } from '@/types/nutrition';

/**
 * One meal type of the day: its title and kcal, a card per AI estimate still running or failed after its sheet closed,
 * a row per meal logged (the foods' names, the meal's kcal and macros; a tap edits it) and "Add" for a new meal of this
 * type.
 */
const props = defineProps<{
    type: MealType;
    meals: Meal[];
    /** AI estimates of this meal still running or failed after their sheet closed. */
    estimates?: BackgroundEstimate[];
}>();
const emit = defineEmits<{ edit: [meal: Meal]; add: [type: MealType] }>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

const titleId = computed(() => `meal-${props.type}-title`);
const kcal = computed(() =>
    props.meals.reduce((sum, meal) => sum + meal.totals.kcal, 0),
);

const names = (meal: Meal) => meal.items.map((item) => item.name).join(', ');

// Protein, carbs and fat in whole grams, each with its bar colour; none when the meal has no macros logged.
const macros = (meal: Meal) => {
    const { proteinG, carbsG, fatG } = meal.totals;

    if (proteinG === 0 && carbsG === 0 && fatG === 0) {
        return null;
    }

    const grams = (value: number) =>
        `${formatGrams(Math.round(value), locale.value)} g`;

    return [
        {
            label: trans('Protein'),
            grams: grams(proteinG),
            nutrient: 'protein' as const,
        },
        {
            label: trans('Carbs'),
            grams: grams(carbsG),
            nutrient: 'carbs' as const,
        },
        { label: trans('Fat'), grams: grams(fatG), nutrient: 'fat' as const },
    ];
};
</script>

<template>
    <section
        :aria-labelledby="titleId"
        class="overflow-hidden rounded-2xl border bg-card"
        :data-meal-section="type"
    >
        <div class="flex items-center gap-2 py-1 pr-1 pl-3">
            <h2 :id="titleId" class="flex-1 font-semibold">
                {{ $t(MEAL_TYPE_LABELS[type]) }}
            </h2>
            <span class="text-sm text-muted-foreground tabular-nums"
                >{{ formatKcal(kcal, locale) }} kcal</span
            >
            <Button
                type="button"
                variant="ghost"
                :id="`add-${type}`"
                class="h-11"
                :aria-label="
                    $t('Add :meal', { meal: $t(MEAL_TYPE_LABELS[type]) })
                "
                @click="emit('add', type)"
            >
                <Plus />
                {{ $t('Add') }}
            </Button>
        </div>
        <ul
            v-if="meals.length > 0 || (estimates ?? []).length > 0"
            class="divide-y border-t"
        >
            <li v-for="estimate in estimates" :key="`estimate-${estimate.id}`">
                <EstimateCard :estimate="estimate" />
            </li>
            <li v-for="meal in meals" :key="meal.id">
                <!-- Names and kcal on the first line; the macros take the full width below, so they fit in Malay too. -->
                <button
                    type="button"
                    class="grid min-h-11 w-full grid-cols-[1fr_auto] items-center gap-x-3 px-3 py-2 text-left outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
                    :data-meal="meal.id"
                    @click="emit('edit', meal)"
                >
                    <span class="min-w-0 truncate"
                        ><span class="sr-only">{{ $t('Edit') }}: </span
                        >{{ names(meal) }}</span
                    >
                    <span class="text-sm tabular-nums"
                        >{{ formatKcal(meal.totals.kcal, locale) }} kcal</span
                    >
                    <!-- The dots match the bars above; the names say which is which, so colour is never the only cue. -->
                    <span
                        v-if="macros(meal)"
                        class="col-span-2 flex flex-wrap gap-x-3 text-xs text-muted-foreground tabular-nums"
                        data-meal-macros
                    >
                        <span
                            v-for="macro in macros(meal)"
                            :key="macro.label"
                            class="inline-flex items-center gap-1"
                            ><NutrientIcon :nutrient="macro.nutrient" />{{
                                macro.label
                            }}
                            {{ macro.grams }}</span
                        >
                    </span>
                </button>
            </li>
        </ul>
        <p v-else class="border-t px-3 py-2 text-sm text-muted-foreground">
            {{ $t('Nothing logged yet') }}
        </p>
    </section>
</template>
