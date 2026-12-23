<script setup lang="ts">
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import { Skeleton } from '@/components/ui/skeleton';
import { usualMealNames } from '@/lib/foodSuggest';
import { foodFromPast, formatKcal } from '@/lib/nutrition';
import type { FoodDraft, UsualMeal } from '@/types/nutrition';

/**
 * "Eat these again": up to 4 meals of the chosen type the user logs most often. A tap adds that meal's foods, with
 * their numbers, as rows (`add`). `meals` is undefined while the deferred prop loads (a one-line skeleton shows);
 * with none, nothing shows.
 */
const props = defineProps<{
    meals?: UsualMeal[];
    locale: string;
}>();
const emit = defineEmits<{ add: [foods: FoodDraft[]] }>();

const MAX_CHIPS = 4;

const chips = computed(() => props.meals?.slice(0, MAX_CHIPS) ?? []);

function chipLabel(meal: UsualMeal): string {
    return `${usualMealNames(meal)} · ${formatKcal(meal.kcal, props.locale)} kcal`;
}
</script>

<template>
    <Skeleton
        v-if="meals === undefined"
        class="h-11 w-2/3 rounded-full"
        aria-hidden="true"
        data-usual-meals-loading
    />
    <section
        v-else-if="chips.length > 0"
        aria-labelledby="meal-usual-title"
        class="space-y-2"
    >
        <h3 id="meal-usual-title" class="text-sm font-medium">
            {{ $t('Eat these again') }}
        </h3>
        <ul class="flex flex-wrap gap-2 p-0.5">
            <li v-for="(meal, i) in chips" :key="i" class="max-w-full">
                <button
                    type="button"
                    class="inline-flex min-h-11 max-w-full items-center gap-1.5 rounded-full border px-3 text-left text-sm outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                    :aria-label="$t('Add :meal', { meal: chipLabel(meal) })"
                    data-usual-meal
                    @click="emit('add', meal.foods.map(foodFromPast))"
                >
                    <Plus class="size-4 shrink-0" aria-hidden="true" />
                    {{ chipLabel(meal) }}
                </button>
            </li>
        </ul>
    </section>
</template>
