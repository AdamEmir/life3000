<script setup lang="ts">
import { computed } from 'vue';
import { roadTaxText } from '@/lib/vehicles';
import type { RoadTax, RoadTaxStatus } from '@/types/vehicles';

/**
 * Road tax status as text and colour (never colour alone), coloured like ServiceStatusBadge; every pair keeps ≥ 4.5:1
 * contrast in light and dark. Renders nothing when no date is set. The text may wrap, so a long label (Malay too)
 * never pushes a 360 px card sideways.
 */
const props = defineProps<{ roadTax: RoadTax }>();

const classes: Record<Exclude<RoadTaxStatus, 'not_set'>, string> = {
    expired: 'bg-red-700 text-white',
    expiring_soon:
        'bg-amber-100 text-amber-950 dark:bg-amber-400/20 dark:text-amber-100',
    valid: 'bg-emerald-100 text-emerald-950 dark:bg-emerald-400/20 dark:text-emerald-100',
};

const colour = computed(() =>
    props.roadTax.status === 'not_set' ? null : classes[props.roadTax.status],
);
</script>

<template>
    <span
        v-if="colour"
        :class="[
            'inline-flex max-w-full min-w-0 items-center rounded-2xl px-2.5 py-0.5 text-xs font-medium',
            colour,
        ]"
        :data-road-tax-status="roadTax.status"
    >
        {{ roadTaxText(roadTax) }}
    </span>
</template>
