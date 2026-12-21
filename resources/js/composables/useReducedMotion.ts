import { usePreferredReducedMotion } from '@vueuse/core';
import { computed } from 'vue';
import type { ComputedRef } from 'vue';

/** Reactive `prefers-reduced-motion: reduce` (follows the OS setting live). */
export function useReducedMotion(): ComputedRef<boolean> {
    const preference = usePreferredReducedMotion();

    return computed(() => preference.value === 'reduce');
}
