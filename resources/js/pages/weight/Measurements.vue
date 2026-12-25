<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { index } from '@/actions/App/Modules/Weight/Http/Controllers/BodyMeasurementController';
import { index as weightIndex } from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import BodyTabs from '@/components/weight/BodyTabs.vue';
import HowToMeasure from '@/components/weight/HowToMeasure.vue';
import MeasurementForm from '@/components/weight/MeasurementForm.vue';
import MeasurementHistory from '@/components/weight/MeasurementHistory.vue';
import SiteChart from '@/components/weight/SiteChart.vue';
import WaistToHeightTile from '@/components/weight/WaistToHeightTile.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import type {
    BodyMeasurement,
    Paginated,
    SiteSummary,
    WaistToHeight,
    WeightRange,
} from '@/types/weight';

defineProps<{
    entries: Paginated<BodyMeasurement>;
    sites: SiteSummary[];
    range: WeightRange;
    ratio: WaistToHeight | null;
    hasHeight: boolean;
    today: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Body', href: weightIndex() }],
    },
});

const ranges: { value: WeightRange; label: string }[] = [
    { value: '1m', label: '1M' },
    { value: '3m', label: '3M' },
    { value: '1y', label: '1Y' },
    { value: 'all', label: 'All' },
];

// The range links show a skeleton over the charts while the new range loads.
const rangeLoading = ref(false);
</script>

<template>
    <Head :title="$t('Measurements')" />

    <div
        class="mx-auto flex w-full max-w-3xl min-w-0 flex-1 flex-col gap-6 p-4"
    >
        <h1 class="text-2xl font-semibold">{{ $t('Body') }}</h1>
        <BodyTabs />

        <Card id="log-measurements" class="scroll-mt-4">
            <CardHeader>
                <CardTitle>{{ $t('Log measurements') }}</CardTitle>
            </CardHeader>
            <CardContent>
                <MeasurementForm :today="today" id-prefix="new" />
            </CardContent>
        </Card>

        <HowToMeasure />

        <WaistToHeightTile :ratio="ratio" :has-height="hasHeight" />

        <section aria-labelledby="measurement-trend-title" class="space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h2 id="measurement-trend-title" class="text-lg font-semibold">
                    {{ $t('Trend') }}
                </h2>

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
                            item.value === range ? 'true' : undefined
                        "
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md px-3 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background aria-[current=true]:bg-primary aria-[current=true]:text-primary-foreground dark:aria-[current=true]:ring-1 dark:aria-[current=true]:ring-ring dark:aria-[current=true]:ring-inset"
                        @start="rangeLoading = true"
                        @finish="rangeLoading = false"
                    >
                        {{ $t(item.label) }}
                    </Link>
                </nav>
            </div>

            <p
                v-if="sites.length === 0"
                class="rounded-xl border border-dashed p-8 text-center text-muted-foreground"
            >
                {{
                    $t(
                        "No measurements yet. Add your waist to see progress the scale can't show.",
                    )
                }}
            </p>

            <div
                v-else
                class="grid gap-3 sm:grid-cols-2"
                :aria-busy="rangeLoading ? 'true' : undefined"
            >
                <template v-if="rangeLoading">
                    <Skeleton
                        v-for="site in sites"
                        :key="site.site"
                        class="h-56 rounded-2xl"
                    />
                </template>
                <template v-else>
                    <SiteChart
                        v-for="site in sites"
                        :key="site.site"
                        :summary="site"
                    />
                </template>
            </div>
        </section>

        <MeasurementHistory :entries="entries" :today="today" />
    </div>
</template>
