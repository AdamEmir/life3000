<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { edit as editBody } from '@/actions/App/Modules/Profile/Http/Controllers/BodyProfileController';
import { index as weightIndex } from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate, formatKg } from '@/lib/format';
import { dashboard } from '@/routes';
import type { LatestWeight } from '@/types/weight';

const props = defineProps<{
    targets: {
        kcal: number;
        proteinG: number;
        carbsG: number;
        fatG: number;
    } | null;
    latestWeight: LatestWeight | null;
    weightChange7d: number | null;
}>();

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
</script>

<template>
    <Head :title="$t('Today')" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ $t('Today') }}</h1>
            <Button as-child>
                <Link :href="weightIndex()">{{ $t('Log weight') }}</Link>
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>{{ $t('Daily targets') }}</CardTitle>
            </CardHeader>
            <CardContent>
                <div v-if="targets" class="grid gap-4">
                    <p class="text-3xl font-semibold">
                        {{ targets.kcal }}
                        <span
                            class="text-base font-normal text-muted-foreground"
                            >kcal</span
                        >
                    </p>
                    <dl class="grid grid-cols-3 gap-3">
                        <div class="rounded-lg border p-3">
                            <dt class="text-sm text-muted-foreground">
                                {{ $t('Protein (g)') }}
                            </dt>
                            <dd class="text-lg font-semibold">
                                {{ targets.proteinG }}
                            </dd>
                        </div>
                        <div class="rounded-lg border p-3">
                            <dt class="text-sm text-muted-foreground">
                                {{ $t('Carbs (g)') }}
                            </dt>
                            <dd class="text-lg font-semibold">
                                {{ targets.carbsG }}
                            </dd>
                        </div>
                        <div class="rounded-lg border p-3">
                            <dt class="text-sm text-muted-foreground">
                                {{ $t('Fat (g)') }}
                            </dt>
                            <dd class="text-lg font-semibold">
                                {{ targets.fatG }}
                            </dd>
                        </div>
                    </dl>
                </div>
                <div v-else class="grid gap-3">
                    <p class="text-muted-foreground">
                        {{
                            $t(
                                'Set your height, age and goal to get daily calorie and macro targets',
                            )
                        }}
                    </p>
                    <div>
                        <Button as-child variant="outline">
                            <Link :href="editBody()">{{
                                $t('Set up your targets')
                            }}</Link>
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>{{ $t('Latest weight') }}</CardTitle>
            </CardHeader>
            <CardContent>
                <div v-if="latestWeight" class="grid gap-3">
                    <p class="text-3xl font-semibold">
                        {{ formatKg(latestWeight.weight_kg, locale) }}
                        <span
                            class="text-base font-normal text-muted-foreground"
                            >kg</span
                        >
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ formatDate(latestWeight.date, locale) }}
                        <template v-if="changeText">
                            · {{ $t('Change over 7 days') }}: {{ changeText }}
                        </template>
                    </p>
                    <div>
                        <Button as-child variant="outline">
                            <Link :href="weightIndex()">{{
                                $t('Weight')
                            }}</Link>
                        </Button>
                    </div>
                </div>
                <p v-else class="text-muted-foreground">
                    {{ $t('Start by logging your weight') }}
                </p>
            </CardContent>
        </Card>
    </div>
</template>
