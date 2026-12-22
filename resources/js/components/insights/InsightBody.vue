<script setup lang="ts">
import { Car, Lightbulb, Scale, Utensils } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import type { Insight, InsightArea } from '@/types/insights';

/**
 * A ready weekly insight: the headline, the observations (each with its area's icon and, for screen readers, its
 * name) and the suggestion for next week. The text is the model's and is shown as text only.
 */
withDefaults(
    defineProps<{
        insight: Insight;
        /** Off where the headline is already shown, e.g. in the trigger of an earlier insight. */
        showHeadline?: boolean;
    }>(),
    { showHeadline: true },
);

const AREAS: Record<InsightArea, { icon: LucideIcon; label: string }> = {
    food: { icon: Utensils, label: 'Food' },
    weight: { icon: Scale, label: 'Weight' },
    car: { icon: Car, label: 'Car' },
    general: { icon: Lightbulb, label: 'General' },
};

const area = (name: string) => AREAS[name as InsightArea] ?? AREAS.general;
</script>

<template>
    <div class="grid gap-4">
        <p
            v-if="showHeadline && insight.headline"
            class="text-lg font-semibold"
        >
            {{ insight.headline }}
        </p>

        <ul v-if="insight.observations.length" class="grid gap-3">
            <li
                v-for="(observation, index) in insight.observations"
                :key="index"
                class="flex gap-3"
            >
                <span
                    class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full bg-muted text-foreground"
                >
                    <component
                        :is="area(observation.area).icon"
                        class="size-4"
                        aria-hidden="true"
                    />
                </span>
                <p class="min-w-0 flex-1">
                    <span class="sr-only"
                        >{{ $t(area(observation.area).label) }}:
                    </span>
                    {{ observation.text }}
                </p>
            </li>
        </ul>

        <div
            v-if="insight.suggestion"
            class="grid gap-1 rounded-xl bg-muted/60 p-3"
        >
            <p class="text-sm font-medium text-muted-foreground">
                {{ $t('Try next week') }}
            </p>
            <p>{{ insight.suggestion }}</p>
        </div>
    </div>
</template>
