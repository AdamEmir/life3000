<script setup lang="ts">
/**
 * Footer row for forms and dialogs: the main action sits on the right, the secondary action directly to its left.
 *
 * Slots:
 * - default: the secondary and main buttons in DOM order (Cancel first, then Save); right-aligned.
 * - destructive: optional whole-record Delete/Remove; pinned to the far left of the same row.
 */
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

defineProps<{ class?: HTMLAttributes['class'] }>();
</script>

<template>
    <div :class="cn('flex flex-wrap items-center gap-2', $props.class)">
        <div v-if="$slots.destructive" class="mr-auto">
            <slot name="destructive" />
        </div>
        <div class="ml-auto flex gap-2">
            <slot />
        </div>
    </div>
</template>
