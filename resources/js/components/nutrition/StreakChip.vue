<script setup lang="ts">
import { CalendarCheck } from '@lucide/vue';

/**
 * The logging streak as a small chip: consecutive days with a meal. Nothing at 0. Screen readers get one
 * sentence; the visible text is hidden from them so it is not read twice.
 */
defineProps<{ count: number }>();
</script>

<template>
    <p
        v-if="count > 0"
        class="inline-flex min-w-0 items-center gap-1.5 rounded-full border bg-card px-3 py-1 text-sm font-medium"
        data-streak-chip
    >
        <CalendarCheck
            aria-hidden="true"
            class="size-4 shrink-0 text-primary"
        />
        <span aria-hidden="true" class="truncate">{{
            $tChoice('{1} :count-day streak|[2,*] :count-day streak', count, {
                count: String(count),
            })
        }}</span>
        <span class="sr-only">{{
            $tChoice(
                '{1} Logging streak: :count day in a row|[2,*] Logging streak: :count days in a row',
                count,
                { count: String(count) },
            )
        }}</span>
    </p>
</template>
