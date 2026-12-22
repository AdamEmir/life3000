<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { formatKcal, MEAL_TYPE_LABELS } from '@/lib/nutrition';
import type { Meal, MealType } from '@/types/nutrition';

/**
 * One meal type of the day: its title and kcal, a row per meal logged (the foods' names and the meal's kcal; a tap
 * edits it) and "Add" for a new meal of this type.
 */
const props = defineProps<{ type: MealType; meals: Meal[] }>();
const emit = defineEmits<{ edit: [meal: Meal]; add: [type: MealType] }>();

const page = usePage();
const locale = computed(() => page.props.locale as string);

const titleId = computed(() => `meal-${props.type}-title`);
const kcal = computed(() =>
    props.meals.reduce((sum, meal) => sum + meal.totals.kcal, 0),
);

const names = (meal: Meal) => meal.items.map((item) => item.name).join(', ');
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
        <ul v-if="meals.length > 0" class="divide-y border-t">
            <li v-for="meal in meals" :key="meal.id">
                <button
                    type="button"
                    class="flex min-h-11 w-full items-center gap-3 px-3 py-2 text-left outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset"
                    :data-meal="meal.id"
                    @click="emit('edit', meal)"
                >
                    <span class="sr-only">{{ $t('Edit') }}:</span>
                    <span class="min-w-0 flex-1 truncate">{{
                        names(meal)
                    }}</span>
                    <span class="shrink-0 text-sm tabular-nums"
                        >{{ formatKcal(meal.totals.kcal, locale) }} kcal</span
                    >
                </button>
            </li>
        </ul>
        <p v-else class="border-t px-3 py-2 text-sm text-muted-foreground">
            {{ $t('Nothing logged yet') }}
        </p>
    </section>
</template>
