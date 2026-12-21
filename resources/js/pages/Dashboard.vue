<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { edit as editBody } from '@/actions/App/Modules/Profile/Http/Controllers/BodyProfileController';
import { index as weightIndex } from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import ThumbZoneAction from '@/components/motion/ThumbZoneAction.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useViewTransition } from '@/composables/useViewTransition';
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

// Navigations to the weight page morph the Latest weight card into its Latest card (view-transition-name
// latest-weight on both); off under reduced motion or without the API.
const viewTransition = useViewTransition();

// Lands in the weight field (see weight/Index.vue).
const logWeightHref = `${weightIndex().url}#log-weight`;
</script>

<template>
    <Head :title="$t('Today')" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ $t('Today') }}</h1>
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

        <!-- Cards enter staggered; an unfinished setup comes first and is emphasised with an accent bar (not a ring,
             which would read as focus). -->
        <div class="motion-stagger flex flex-col gap-4" data-motion="stagger">
            <Card
                :class="targets ? undefined : 'border-l-4 border-l-primary'"
                :data-emphasis="targets ? undefined : 'setup'"
                style="--stagger-index: 0"
            >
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
                                <Link :href="editBody()" prefetch>{{
                                    $t('Set up your targets')
                                }}</Link>
                            </Button>
                        </div>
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
        </div>

        <ThumbZoneAction>
            <Button as-child class="h-12 w-full text-base">
                <Link
                    :href="logWeightHref"
                    prefetch
                    :view-transition="viewTransition.enabled.value"
                    >{{ $t('Log weight') }}</Link
                >
            </Button>
        </ThumbZoneAction>
    </div>
</template>
