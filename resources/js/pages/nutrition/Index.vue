<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useReloadOnResume } from '@/composables/useReloadOnResume';
import { index } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodDayController';
import { index as trends } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodTrendsController';
import ThumbZoneAction from '@/components/motion/ThumbZoneAction.vue';
import DayNav from '@/components/nutrition/DayNav.vue';
import MealForm from '@/components/nutrition/MealForm.vue';
import MealSection from '@/components/nutrition/MealSection.vue';
import WaterRow from '@/components/water/WaterRow.vue';
import MoreNutrients from '@/components/nutrition/MoreNutrients.vue';
import NutritionSummary from '@/components/nutrition/NutritionSummary.vue';
import SavedFoodsSheet from '@/components/nutrition/SavedFoodsSheet.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import VehicleSheet from '@/components/vehicles/VehicleSheet.vue';
import { MEAL_TYPES } from '@/lib/nutrition';
import type { WaterDay } from '@/types/water';
import type {
    BackgroundEstimate,
    DayProgress,
    NutrientLimits,
    HistoryFood,
    Meal,
    MealType,
    SavedFood,
    UsualMeals,
} from '@/types/nutrition';

const props = defineProps<{
    /** The shown day, Y-m-d. */
    date: string;
    today: string;
    previousDate: string;
    nextDate: string | null;
    meals: Meal[];
    /** AI estimates of this day still running or failed after their sheet closed. */
    estimates: BackgroundEstimate[];
    day: DayProgress;
    /** Glasses of water on the shown day against the goal. */
    water: WaterDay;
    /** Days of the shown week with at least one meal. */
    loggedDates: string[];
    nutrientLimits: NutrientLimits;
    savedFoods: SavedFood[];
    suggestedMealType: MealType;
    /** Whether an AI provider is configured: the meal sheet then offers Photo and Estimate. */
    aiAvailable: boolean;
    /** Deferred ('history' group): undefined until loaded, right after the page paints. */
    usualMeals?: UsualMeals;
    /** Deferred ('history' group): undefined until loaded, right after the page paints. */
    foodHistory?: HistoryFood[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Food', href: index() }] },
});

const mealsOf = (type: MealType) =>
    props.meals.filter((meal) => meal.mealType === type);
const estimatesOf = (type: MealType) =>
    props.estimates.filter((estimate) => estimate.mealType === type);

// While an estimate runs in the background, its meal, the totals and the estimates are fetched again every 3 s, so
// the saved meal replaces the "Analysing food…" card. A partial reload keeps an open sheet's input.
const ESTIMATE_POLL_MS = 3000;
let estimateTimer: ReturnType<typeof setTimeout> | undefined;
const estimating = computed(() =>
    props.estimates.some((estimate) => estimate.status === 'pending'),
);

function pollEstimates() {
    clearTimeout(estimateTimer);

    if (estimating.value) {
        estimateTimer = setTimeout(
            () =>
                router.reload({
                    only: ['estimates', 'meals', 'day', 'water', 'loggedDates'],
                    onFinish: pollEstimates,
                }),
            ESTIMATE_POLL_MS,
        );
    }
}

watch(estimating, pollEstimates);
onMounted(pollEstimates);
onBeforeUnmount(() => clearTimeout(estimateTimer));

// The meal sheet: a new meal of a type, or an edit. The form is re-keyed on every open (a fresh client key).
// Totals are not updated optimistically: they come from the server, and the sheet closes when the save succeeds.
const mealOpen = ref(false);
const editingMeal = ref<Meal | undefined>();
const newType = ref<MealType>(props.suggestedMealType);
const mealKey = ref(0);
const savedOpen = ref(false);
const returnFocus = ref<string | undefined>();

// Past midnight "today" moves: when the app is resumed, the props (today, the shown day, the suggested type) are
// fetched again. Not while a sheet is open, so typed input is never lost; it is fetched when the sheet closes.
useReloadOnResume(() => mealOpen.value || savedOpen.value);

function logFood(type: MealType = props.suggestedMealType) {
    editingMeal.value = undefined;
    newType.value = type;
    mealKey.value++;
    returnFocus.value = undefined;
    mealOpen.value = true;
}

function editMeal(meal: Meal) {
    editingMeal.value = meal;
    mealKey.value++;
    returnFocus.value = undefined;
    mealOpen.value = true;
}

// The deleted meal's row is gone: focus goes to its section's Add button, not to the page body.
function onDeleted(type: MealType) {
    returnFocus.value = `add-${type}`;
    mealOpen.value = false;
}

// A new meal opens on "What did you eat?" (with or without AI); an edit on the sheet's default.
const mealFocus = computed(() => (editingMeal.value ? undefined : 'meal-text'));

const mealTitle = computed(() =>
    editingMeal.value ? trans('Edit meal') : trans('Log food'),
);

// Today's "Log food" links here with #add-food: open a new meal, then drop the hash so a reload does not reopen it.
onMounted(() => {
    if (window.location.hash === '#add-food') {
        logFood();
        window.history.replaceState(
            window.history.state,
            '',
            window.location.pathname + window.location.search,
        );
    }
});
</script>

<template>
    <Head :title="$t('Food')" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="min-w-0 text-2xl font-semibold">{{ $t('Food') }}</h1>
            <div class="flex gap-2">
                <Button as-child variant="outline" class="h-11">
                    <Link :href="trends()">{{ $t('Trends') }}</Link>
                </Button>
                <Button
                    variant="outline"
                    class="h-11"
                    data-open-my-foods
                    @click="savedOpen = true"
                >
                    {{ $t('My foods') }}
                </Button>
                <!-- Phones get the same action in the thumb zone instead. -->
                <Button class="h-11 max-md:hidden" @click="logFood()">
                    {{ $t('Log food') }}
                </Button>
            </div>
        </header>

        <DayNav :date="date" :today="today" :logged-dates="loggedDates" />

        <Card>
            <CardContent>
                <NutritionSummary :day="day" />
                <MoreNutrients
                    class="mt-3"
                    :eaten="day.eaten"
                    :limits="nutrientLimits"
                />
                <WaterRow :water="water" class="mt-3 border-t pt-3" />
            </CardContent>
        </Card>

        <MealSection
            v-for="type in MEAL_TYPES"
            :key="type"
            :type="type"
            :meals="mealsOf(type)"
            :estimates="estimatesOf(type)"
            @add="logFood"
            @edit="editMeal"
        />

        <ThumbZoneAction>
            <Button class="h-12 w-full rounded-xl text-base" @click="logFood()">
                {{ $t('Log food') }}
            </Button>
        </ThumbZoneAction>

        <VehicleSheet
            v-model:open="mealOpen"
            :title="mealTitle"
            :description="trans('Kcal and macros are for the amount eaten.')"
            :focus="mealFocus"
            :return-focus="returnFocus"
        >
            <MealForm
                :key="mealKey"
                :meal="editingMeal"
                :meal-type="newType"
                :date="date"
                :today="today"
                :saved-foods="savedFoods"
                :usual-meals="usualMeals"
                :food-history="foodHistory"
                :ai-available="aiAvailable"
                @done="mealOpen = false"
                @deleted="onDeleted"
                @cancel="mealOpen = false"
            />
        </VehicleSheet>

        <SavedFoodsSheet v-model:open="savedOpen" :saved-foods="savedFoods" />
    </div>
</template>
