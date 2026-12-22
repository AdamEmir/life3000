<script setup lang="ts">
import { statusLabels } from '@/lib/vehicles';
import type { ServiceStatus } from '@/types/vehicles';

/** Status as text and colour (never colour alone); every pair keeps ≥ 4.5:1 contrast in light and dark. */
defineProps<{ status: ServiceStatus }>();

const classes: Record<ServiceStatus, string> = {
    overdue: 'bg-red-700 text-white',
    due_soon:
        'bg-amber-100 text-amber-950 dark:bg-amber-400/20 dark:text-amber-100',
    ok: 'bg-emerald-100 text-emerald-950 dark:bg-emerald-400/20 dark:text-emerald-100',
    unknown: 'bg-muted text-foreground',
};
</script>

<template>
    <span
        :class="[
            'inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap',
            classes[status],
        ]"
        :data-status="status"
    >
        {{ $t(statusLabels[status]) }}
    </span>
</template>
