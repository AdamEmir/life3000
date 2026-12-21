<script setup lang="ts">
import type { Component, HTMLAttributes } from 'vue';

/**
 * Icon that cross-fades with a short blur when it changes: the old icon leaves (opacity 0, blur 4px, scale .8)
 * while the new one enters in reverse, both stacked in one grid cell so nothing shifts. Change `state` to swap;
 * the wrapper exposes it as `data-icon-state`. Reduced motion: an instant swap.
 */
defineProps<{
    icon: Component;
    /** Identity of the current icon; a new value runs the cross-fade. */
    state: string;
    /** Classes for the icon itself (size, stroke, spin). */
    iconClass?: HTMLAttributes['class'];
}>();
</script>

<template>
    <span
        class="motion-icon-stack shrink-0"
        :data-icon-state="state"
        aria-hidden="true"
    >
        <Transition name="motion-crossfade">
            <span :key="state" class="inline-flex">
                <component :is="icon" :class="iconClass" />
            </span>
        </Transition>
    </span>
</template>
