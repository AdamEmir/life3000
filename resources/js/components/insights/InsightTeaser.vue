<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import InsightController from '@/actions/App/Modules/Insights/Http/Controllers/InsightController';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { InsightTeaser } from '@/types/insights';

/**
 * The weekly insight card on Today: the model's headline when ready, with the not-medical-advice note; else where
 * the insight is (being written, failed, on its way, or not coming for a week with too few logged days), with a link
 * to the Insights page.
 */
defineProps<{ insight: InsightTeaser }>();
</script>

<template>
    <Card data-card="insight">
        <CardHeader>
            <CardTitle>{{ $t("This week's insight") }}</CardTitle>
        </CardHeader>
        <CardContent class="grid gap-3">
            <template v-if="insight.status === 'ready'">
                <p class="text-lg font-semibold">{{ insight.headline }}</p>
                <p class="text-xs text-muted-foreground">
                    {{ $t('Estimates from your logs, not medical advice.') }}
                </p>
                <div>
                    <Button as-child variant="outline" class="h-11">
                        <Link :href="InsightController.index()" prefetch>{{
                            $t('Read your insight')
                        }}</Link>
                    </Button>
                </div>
            </template>

            <p
                v-else-if="insight.status === 'pending'"
                class="text-muted-foreground"
            >
                {{ $t('Your weekly insight is being written.') }}
            </p>

            <template v-else>
                <p class="text-muted-foreground">
                    <template v-if="insight.status === 'failed'">{{
                        $t("Couldn't write this week's insight.")
                    }}</template>
                    <template v-else-if="insight.status === 'upcoming'">{{
                        $t('Your weekly insight is on its way.')
                    }}</template>
                    <template v-else>{{
                        $t(
                            'Your weekly insight arrives on Monday morning. Log on at least :count days in a week to get one.',
                            { count: String(insight.minLoggedDays) },
                        )
                    }}</template>
                </p>
                <div>
                    <Button as-child variant="outline" class="h-11">
                        <Link :href="InsightController.index()" prefetch>{{
                            insight.status === 'failed'
                                ? $t('Open Insights')
                                : $t('Insights')
                        }}</Link>
                    </Button>
                </div>
            </template>
        </CardContent>
    </Card>
</template>
