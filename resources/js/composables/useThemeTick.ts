import { onBeforeUnmount, onMounted, ref } from 'vue';
import type { Ref } from 'vue';

/**
 * A counter bumped whenever the `<html>` class list changes (light/dark/system).
 *
 * Read it inside a `computed` that pulls colours from CSS variables so the
 * colours are read again after a theme switch.
 */
export function useThemeTick(): Ref<number> {
    const tick = ref(0);
    let observer: MutationObserver | null = null;

    onMounted(() => {
        observer = new MutationObserver(() => tick.value++);
        observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class'],
        });
    });

    onBeforeUnmount(() => observer?.disconnect());

    return tick;
}
