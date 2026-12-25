<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { index as foodIndex } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodDayController';
import { index } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodTrendsController';
import NutrientAverages from '@/components/nutrition/NutrientAverages.vue';
import TrendChart from '@/components/nutrition/TrendChart.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { MIN_CHART_DAYS } from '@/lib/foodTrends';
import { formatGrams, formatKcal } from '@/lib/nutrition';
import { edit as editBody } from '@/routes/profile/body';
import type { FoodTrendRange, FoodTrends } from '@/types/nutrition';

const props = defineProps<{ trends: FoodTrends }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Food', href: foodIndex() },
            { title: 'Trends', href: index() },
        ],
    },
});

const page = usePage();
const locale = computed(() => page.props.locale as string);

const ranges: { value: FoodTrendRange; label: string }[] = [
    { value: '7d', label: '7 days' },
    { value: '30d', label: '30 days' },
    { value: '90d', label: '90 days' },
];

// The range links show a skeleton over the charts while the new range loads.
const rangeLoading = ref(false);

const kcalPoints = computed(() =>
    props.trends.days.map((d) => ({ date: d.date, value: d.kcal })),
);
const proteinPoints = computed(() =>
    props.trends.days.map((d) => ({ date: d.date, value: d.proteinG })),
);

const showCharts = computed(() => props.trends.loggedDays >= MIN_CHART_DAYS);
</script>

<template>
    <Head :title="$t('Trends')" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-2xl font-semibold">{{ $t('Trends') }}</h1>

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
                        item.value === trends.range ? 'true' : undefined
                    "
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md px-3 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background aria-[current=true]:bg-primary aria-[current=true]:text-primary-foreground dark:aria-[current=true]:ring-1 dark:aria-[current=true]:ring-ring dark:aria-[current=true]:ring-inset"
                    @start="rangeLoading = true"
                    @finish="rangeLoading = false"
                >
                    {{ $t(item.label) }}
                </Link>
            </nav>
        </header>

        <Card v-if="trends.loggedDays === 0">
            <CardContent
                class="flex flex-col items-center gap-3 p-8 text-center"
            >
                <p class="text-muted-foreground">
                    {{ $t('No food logged in this range yet.') }}
                </p>
                <Button as-child variant="outline" class="h-11">
                    <Link :href="foodIndex()">{{ $t('Food') }}</Link>
                </Button>
            </CardContent>
        </Card>

        <template v-else>
            <Card>
                <CardHeader>
                    <CardTitle>{{ $t('Calories') }}</CardTitle>
                </CardHeader>
                <CardContent class="min-w-0">
                    <TrendChart
                        v-if="showCharts"
                        :points="kcalPoints"
                        :target="trends.targets?.kcal ?? null"
                        unit="kcal"
                        :label="$t('Calories')"
                        :loading="rangeLoading"
                    />
                    <p v-else class="text-muted-foreground">
                        {{
                            $t(
                                'Log food on a few more days to see a chart. So far: :value :unit a day on average over :count days.',
                                {
                                    value: formatKcal(
                                        trends.averages.kcal ?? 0,
                                        locale,
                                    ),
                                    unit: 'kcal',
                                    count: String(trends.loggedDays),
                                },
                            )
                        }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{{ $t('Protein') }}</CardTitle>
                </CardHeader>
                <CardContent class="min-w-0">
                    <TrendChart
                        v-if="showCharts"
                        :points="proteinPoints"
                        :target="trends.targets?.proteinG ?? null"
                        unit="g"
                        :label="$t('Protein')"
                        :loading="rangeLoading"
                    />
                    <p v-else class="text-muted-foreground">
                        {{
                            $t(
                                'Log food on a few more days to see a chart. So far: :value :unit a day on average over :count days.',
                                {
                                    value: formatGrams(
                                        trends.averages.proteinG ?? 0,
                                        locale,
                                    ),
                                    unit: 'g',
                                    count: String(trends.loggedDays),
                                },
                            )
                        }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{{ $t('Averages per logged day') }}</CardTitle>
                </CardHeader>
                <CardContent class="min-w-0">
                    <NutrientAverages
                        :averages="trends.averages"
                        :limits="trends.limits"
                        :logged-days="trends.loggedDays"
                    />
                </CardContent>
            </Card>
        </template>

        <div class="space-y-1 text-sm text-muted-foreground">
            <p v-if="trends.targets === null">
                <Link
                    :href="editBody()"
                    class="inline-flex min-h-11 items-center rounded-md text-foreground underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >{{ $t('Set up targets to compare.') }}</Link
                >
            </p>
            <p v-else>{{ $t('Targets shown are your current targets.') }}</p>
        </div>
    </div>
</template>
