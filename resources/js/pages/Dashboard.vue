<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { edit as editBody } from '@/actions/App/Modules/Profile/Http/Controllers/BodyProfileController';
import VehicleController from '@/actions/App/Modules/Vehicles/Http/Controllers/VehicleController';
import { index as weightIndex } from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import { index as foodIndex } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodDayController';
import InsightTeaser from '@/components/insights/InsightTeaser.vue';
import WaterRow from '@/components/water/WaterRow.vue';
import StreakChip from '@/components/nutrition/StreakChip.vue';
import WeekStrip from '@/components/nutrition/WeekStrip.vue';
import NutritionSummary from '@/components/nutrition/NutritionSummary.vue';
import ThumbZoneAction from '@/components/motion/ThumbZoneAction.vue';
import ServiceStatusBadge from '@/components/vehicles/ServiceStatusBadge.vue';
import GoalEstimateLine from '@/components/weight/GoalEstimateLine.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useReloadOnResume } from '@/composables/useReloadOnResume';
import { useViewTransition } from '@/composables/useViewTransition';
import { formatDate, formatKg } from '@/lib/format';
import { formatKcal, MEAL_TYPE_LABELS } from '@/lib/nutrition';
import { dueText } from '@/lib/vehicles';
import { dashboard } from '@/routes';
import type { InsightTeaser as InsightTeaserData } from '@/types/insights';
import type { DayProgress, Meal } from '@/types/nutrition';
import type { NextVehicleService } from '@/types/vehicles';
import type { WaterDay } from '@/types/water';
import type { GoalEstimate, LatestWeight } from '@/types/weight';

const props = defineProps<{
    day: DayProgress;
    meals: Meal[];
    latestWeight: LatestWeight | null;
    weightChange7d: number | null;
    goalEstimate: GoalEstimate;
    nextService: NextVehicleService | null;
    hasVehicles: boolean;
    /** Today's glasses of water against the goal. */
    water: WaterDay;
    /** Today's local date, Y-m-d. */
    today: string;
    /** Days in a row with a meal. */
    streak: number;
    /** Days of this week (Monday to Sunday) with a meal. */
    loggedDates: string[];
    /** The weekly insight card; null without an AI provider (the card is hidden). */
    insight: InsightTeaserData | null;
}>();

// Past midnight "today" moves: fetch the props again when the app is resumed.
useReloadOnResume();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Today',
                href: dashboard(),
            },
        ],
    },
});

const page = usePage();
const locale = computed(() => page.props.locale as string);

const changeText = computed(() => {
    if (props.weightChange7d === null) {
        return null;
    }

    const sign = props.weightChange7d > 0 ? '+' : '';

    return `${sign}${formatKg(props.weightChange7d, locale.value)} kg`;
});

// Navigations to the weight page morph the Latest weight card into its Latest card (view-transition-name
// latest-weight on both); off under reduced motion or without the API.
const viewTransition = useViewTransition();

// Lands in the weight field (see weight/Index.vue).
const logWeightHref = `${weightIndex().url}#log-weight`;

// Opens the new meal sheet (see nutrition/Index.vue).
const logFoodHref = `${foodIndex().url}#add-food`;

const mealLine = (meal: Meal) =>
    [
        trans(MEAL_TYPE_LABELS[meal.mealType]),
        meal.items.map((item) => item.name).join(', '),
        `${formatKcal(meal.totals.kcal, locale.value)} kcal`,
    ].join(' · ');
</script>

<template>
    <Head :title="$t('Today')" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
        <div class="flex items-center justify-between gap-3">
            <div class="flex min-w-0 items-center gap-3">
                <h1 class="text-2xl font-semibold">{{ $t('Today') }}</h1>
                <StreakChip :count="streak" />
            </div>
            <!-- Phones get the same action in the thumb zone instead. -->
            <Button as-child class="hidden md:inline-flex">
                <Link
                    :href="logWeightHref"
                    prefetch
                    :view-transition="viewTransition.enabled.value"
                    >{{ $t('Log weight') }}</Link
                >
            </Button>
        </div>

        <nav :aria-label="$t('This week')">
            <WeekStrip
                :date="today"
                :today="today"
                :logged-dates="loggedDates"
            />
        </nav>

        <!-- Cards enter staggered; an unfinished setup comes first and is emphasised with an accent bar (not a ring,
             which would read as focus). -->
        <div class="motion-stagger flex flex-col gap-4" data-motion="stagger">
            <Card
                :class="
                    day.targets ? undefined : 'border-l-4 border-l-progress'
                "
                :data-emphasis="day.targets ? undefined : 'setup'"
                data-card="food"
                style="--stagger-index: 0"
            >
                <CardHeader>
                    <CardTitle>{{ $t('Food today') }}</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-4">
                    <p v-if="!day.targets" class="text-muted-foreground">
                        {{
                            $t(
                                'Set your height, age and goal to get daily calorie and macro targets',
                            )
                        }}
                    </p>
                    <NutritionSummary :day="day" compact />
                    <ul v-if="meals.length" class="grid gap-1 text-sm">
                        <li v-for="meal in meals.slice(0, 2)" :key="meal.id">
                            {{ mealLine(meal) }}
                        </li>
                        <li
                            v-if="meals.length > 2"
                            class="text-muted-foreground"
                        >
                            {{
                                $t('+ :count more', {
                                    count: String(meals.length - 2),
                                })
                            }}
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        {{ $t('Nothing logged yet') }}
                    </p>
                    <WaterRow :water="water" class="border-t pt-4" />
                    <div>
                        <Button as-child variant="outline" class="h-11">
                            <Link :href="foodIndex()" prefetch>{{
                                $t('Food')
                            }}</Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <Card
                class="[view-transition-name:latest-weight]"
                style="--stagger-index: 1"
            >
                <CardHeader>
                    <CardTitle>{{ $t('Latest weight') }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <div v-if="latestWeight" class="grid gap-3">
                        <p class="text-3xl font-semibold">
                            {{ formatKg(latestWeight.weightKg, locale) }}
                            <span
                                class="text-base font-normal text-muted-foreground"
                                >kg</span
                            >
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ formatDate(latestWeight.date, locale) }}
                            <template v-if="changeText">
                                · {{ $t('Change over 7 days') }}:
                                {{ changeText }}
                            </template>
                        </p>
                        <GoalEstimateLine
                            :estimate="goalEstimate"
                            :show-set-goal="false"
                        />
                        <div>
                            <Button as-child variant="outline">
                                <Link
                                    :href="weightIndex()"
                                    prefetch
                                    :view-transition="
                                        viewTransition.enabled.value
                                    "
                                    >{{ $t('Weight') }}</Link
                                >
                            </Button>
                        </div>
                    </div>
                    <p v-else class="text-muted-foreground">
                        {{ $t('Start by logging your weight') }}
                    </p>
                </CardContent>
            </Card>

            <Card style="--stagger-index: 2" data-card="car">
                <CardHeader>
                    <CardTitle>{{ $t('Next car service') }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <div v-if="nextService" class="grid gap-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-lg font-semibold">
                                {{ nextService.service.name }}
                            </p>
                            <ServiceStatusBadge
                                :status="nextService.service.status"
                            />
                        </div>
                        <p class="text-sm text-muted-foreground">
                            {{ nextService.vehicleName }} ·
                            {{ dueText(nextService.service, locale) }}
                        </p>
                        <div>
                            <Button as-child variant="outline">
                                <Link
                                    :href="
                                        VehicleController.show(
                                            nextService.vehicleId,
                                        )
                                    "
                                    prefetch
                                    >{{ nextService.vehicleName }}</Link
                                >
                            </Button>
                        </div>
                    </div>
                    <div v-else class="grid gap-3">
                        <p class="text-muted-foreground">
                            {{
                                hasVehicles
                                    ? $t('Log a service to see what is due.')
                                    : $t(
                                          'Add your car to see what service is due next.',
                                      )
                            }}
                        </p>
                        <div>
                            <Button as-child variant="outline">
                                <Link
                                    :href="VehicleController.index()"
                                    prefetch
                                    >{{
                                        hasVehicles
                                            ? $t('Car')
                                            : $t('Add your car')
                                    }}</Link
                                >
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <InsightTeaser
                v-if="insight"
                :insight="insight"
                style="--stagger-index: 3"
            />
        </div>

        <ThumbZoneAction>
            <Button as-child class="h-12 w-full rounded-xl text-base">
                <Link :href="logFoodHref" prefetch>{{ $t('Log food') }}</Link>
            </Button>
        </ThumbZoneAction>
    </div>
</template>
