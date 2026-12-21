<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { index } from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import WeightChart from '@/components/weight/WeightChart.vue';
import WeightEntryForm from '@/components/weight/WeightEntryForm.vue';
import WeightHistory from '@/components/weight/WeightHistory.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate, formatKg } from '@/lib/format';
import type {
    LatestWeight,
    Paginated,
    WeightEntry,
    WeightPoint,
    WeightRange,
} from '@/types/weight';

const props = defineProps<{
    entries: Paginated<WeightEntry>;
    series: WeightPoint[];
    range: WeightRange;
    latest: LatestWeight | null;
    change: number | null;
    today: string;
    goalKg: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Weight', href: index() }],
    },
});

const page = usePage();
const locale = computed(() => page.props.locale as string);

const ranges: { value: WeightRange; label: string }[] = [
    { value: '1m', label: '1M' },
    { value: '3m', label: '3M' },
    { value: '1y', label: '1Y' },
    { value: 'all', label: 'All' },
];

const changeText = computed(() => {
    if (props.change === null) {
        return '–';
    }

    const sign = props.change > 0 ? '+' : '';

    return `${sign}${formatKg(props.change, locale.value)} kg`;
});
</script>

<template>
    <Head :title="$t('Weight')" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <h1 class="text-2xl font-semibold">{{ $t('Weight') }}</h1>

        <Card>
            <CardHeader>
                <CardTitle>{{ $t('Log weight') }}</CardTitle>
            </CardHeader>
            <CardContent>
                <WeightEntryForm :today="today" id-prefix="new" />
            </CardContent>
        </Card>

        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <div class="rounded-xl border p-3">
                <dt class="text-sm text-muted-foreground">
                    {{ $t('Latest') }}
                </dt>
                <dd class="text-xl font-semibold">
                    {{
                        latest
                            ? `${formatKg(latest.weight_kg, locale)} kg`
                            : '–'
                    }}
                </dd>
                <dd v-if="latest" class="text-sm text-muted-foreground">
                    {{ formatDate(latest.date, locale) }}
                </dd>
            </div>
            <div class="rounded-xl border p-3">
                <dt class="text-sm text-muted-foreground">
                    {{ $t('Change in range') }}
                </dt>
                <dd class="text-xl font-semibold">{{ changeText }}</dd>
            </div>
            <div v-if="goalKg !== null" class="rounded-xl border p-3">
                <dt class="text-sm text-muted-foreground">{{ $t('Goal') }}</dt>
                <dd class="text-xl font-semibold">
                    {{ formatKg(goalKg, locale) }} kg
                </dd>
            </div>
        </dl>

        <section aria-labelledby="weight-trend-title" class="space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h2 id="weight-trend-title" class="text-lg font-semibold">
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
                        :aria-current="
                            item.value === range ? 'true' : undefined
                        "
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md px-3 text-sm font-medium outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-[current=true]:bg-primary aria-[current=true]:text-primary-foreground"
                    >
                        {{ $t(item.label) }}
                    </Link>
                </nav>
            </div>

            <WeightChart :series="series" :goal-kg="goalKg" />
        </section>

        <WeightHistory :entries="entries" :today="today" />
    </div>
</template>
