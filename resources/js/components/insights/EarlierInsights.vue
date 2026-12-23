<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import InsightBody from '@/components/insights/InsightBody.vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { formatDate } from '@/lib/format';
import type { Insight } from '@/types/insights';

/**
 * The ready insights of older weeks, newest first, each folded behind its week and headline, with the
 * not-medical-advice note. Hidden when there are none.
 */
defineProps<{ insights: Insight[] }>();

const page = usePage();
const locale = computed(() => page.props.locale as string);
</script>

<template>
    <section
        v-if="insights.length"
        aria-labelledby="earlier-insights-title"
        class="grid gap-3"
    >
        <h2 id="earlier-insights-title" class="text-lg font-semibold">
            {{ $t('Earlier insights') }}
        </h2>

        <ul class="grid gap-2">
            <li v-for="insight in insights" :key="insight.id">
                <Collapsible
                    v-slot="{ open }"
                    class="rounded-2xl border bg-card text-card-foreground shadow-sm"
                >
                    <CollapsibleTrigger
                        class="flex min-h-11 w-full items-center gap-3 rounded-2xl px-4 py-3 text-left outline-none hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                    >
                        <span class="grid min-w-0 flex-1 gap-0.5">
                            <span class="text-sm text-muted-foreground">
                                {{
                                    $t('Week of :date', {
                                        date: formatDate(
                                            insight.periodStart,
                                            locale,
                                        ),
                                    })
                                }}
                            </span>
                            <span class="font-medium">{{
                                insight.headline
                            }}</span>
                        </span>
                        <ChevronDown
                            class="size-4 shrink-0 transition-transform motion-reduce:transition-none"
                            :class="open ? 'rotate-180' : undefined"
                            aria-hidden="true"
                        />
                    </CollapsibleTrigger>
                    <CollapsibleContent class="px-4 pb-4">
                        <InsightBody
                            :insight="insight"
                            :show-headline="false"
                        />
                    </CollapsibleContent>
                </Collapsible>
            </li>
        </ul>

        <!-- Here too, so the note stays with the model's text when This week's card is hidden. -->
        <p class="text-xs text-muted-foreground">
            {{ $t('Estimates from your logs, not medical advice.') }}
        </p>
    </section>
</template>
