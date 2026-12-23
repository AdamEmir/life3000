<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { RotateCcw } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import InsightController from '@/actions/App/Modules/Insights/Http/Controllers/InsightController';
import InputError from '@/components/InputError.vue';
import InsightBody from '@/components/insights/InsightBody.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { focusFirstError } from '@/lib/focusFirstError';
import { formatDate } from '@/lib/format';
import type { ThisWeek } from '@/types/insights';

/**
 * The insight of the last complete week: ready, being written (the page polls meanwhile), failed with Try again,
 * on its way, or not coming (too few logged days). A refused retry (the day's retries used up) shows its error under
 * the button and takes the focus; the error is kept here, so the next poll does not wipe it.
 */
const props = defineProps<{
    thisWeek: ThisWeek;
    /** Whether an AI provider is configured; without one nothing can be retried. */
    available: boolean;
}>();

const page = usePage();
const locale = computed(() => page.props.locale as string);
const retryError = ref<string | undefined>();

const period = computed(
    () =>
        `${formatDate(props.thisWeek.periodStart, locale.value)} – ${formatDate(props.thisWeek.periodEnd, locale.value)}`,
);

const insight = computed(() => props.thisWeek.insight);
const root = ref<HTMLElement | null>(null);
const heading = ref<HTMLElement | null>(null);
const retrying = ref(false);

function retry() {
    if (!insight.value || retrying.value) {
        return;
    }

    router.post(
        InsightController.retry(insight.value.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (retrying.value = true),
            onFinish: () => (retrying.value = false),
            // The button is gone once the insight is pending: the focus moves to the status that replaced it, else
            // (already written meanwhile) to the card's heading.
            onSuccess: () => {
                retryError.value = undefined;
                void nextTick(() =>
                    (
                        root.value?.querySelector<HTMLElement>(
                            '[data-insight-status]',
                        ) ?? heading.value
                    )?.focus(),
                );
            },
            onError: (errors) => {
                retryError.value = errors.retry;
                void focusFirstError(root.value);
            },
        },
    );
}
</script>

<template>
    <Card aria-labelledby="this-week-title" role="region">
        <CardHeader>
            <h2
                id="this-week-title"
                ref="heading"
                tabindex="-1"
                class="rounded-lg leading-none font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
            >
                {{ $t("This week's insight") }}
            </h2>
            <CardDescription>{{ period }}</CardDescription>
        </CardHeader>

        <CardContent>
            <div ref="root">
                <InsightBody
                    v-if="insight?.status === 'ready'"
                    :insight="insight"
                />

                <div
                    v-else-if="insight?.status === 'pending'"
                    role="status"
                    tabindex="-1"
                    data-insight-status
                    class="flex items-center gap-2 rounded-lg outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                >
                    <Spinner
                        aria-hidden="true"
                        class="motion-reduce:animate-none"
                    />
                    <span>{{ $t('Writing your insight…') }}</span>
                </div>

                <div
                    v-else-if="insight?.status === 'failed'"
                    class="grid gap-3"
                >
                    <p>{{ $t("Couldn't write this insight.") }}</p>
                    <div v-if="available">
                        <Button
                            type="button"
                            variant="outline"
                            class="h-11"
                            :disabled="retrying"
                            :aria-describedby="
                                retryError ? 'insight-retry-error' : undefined
                            "
                            @click="retry"
                        >
                            <RotateCcw aria-hidden="true" />
                            {{ $t('Try again') }}
                        </Button>
                    </div>
                    <InputError
                        id="insight-retry-error"
                        :message="retryError"
                        :tabindex="-1"
                        data-error-focus=""
                    />
                </div>

                <p v-else-if="thisWeek.status === 'upcoming'">
                    {{ $t('Your weekly insight is on its way.') }}
                </p>

                <div v-else class="grid gap-1">
                    <p>
                        {{
                            $t(
                                'Log on at least :count days in a week to get an insight.',
                                { count: String(thisWeek.minLoggedDays) },
                            )
                        }}
                    </p>
                    <p class="text-muted-foreground">
                        {{ $t('Your next insight arrives on Monday morning.') }}
                    </p>
                </div>
            </div>
        </CardContent>

        <CardFooter>
            <p class="text-sm text-muted-foreground">
                {{ $t('Estimates from your logs, not medical advice.') }}
            </p>
        </CardFooter>
    </Card>
</template>
