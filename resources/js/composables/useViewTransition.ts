import { computed } from 'vue';
import { useReducedMotion } from '@/composables/useReducedMotion';

/** True when the browser has the View Transitions API (false on the server and in older Firefox). */
export function supportsViewTransitions(): boolean {
    return (
        typeof document !== 'undefined' &&
        typeof document.startViewTransition === 'function'
    );
}

/**
 * Shared-element transitions with the View Transitions API.
 *
 * `enabled` is false without browser support or under reduced motion; pass it to an Inertia `<Link
 * :view-transition>` and the visit morphs elements that share a `view-transition-name`. `run(update)` wraps a
 * client-side DOM change; when transitions are off it just runs the update (an instant change). While a
 * transition runs, `<html>` carries `data-view-transition="running"`.
 */
export function useViewTransition() {
    const reduced = useReducedMotion();
    const enabled = computed(() => !reduced.value && supportsViewTransitions());

    async function run(update: () => void | Promise<void>): Promise<void> {
        if (!enabled.value) {
            await update();

            return;
        }

        const root = document.documentElement;
        root.dataset.viewTransition = 'running';

        const transition = document.startViewTransition(update);
        // A skipped transition (another one started, or a duplicate name) rejects `ready`; the update still ran.
        transition.ready.catch(() => undefined);

        try {
            // Errors from the update itself surface here; `finished` only says the animation is over.
            await transition.updateCallbackDone;
            await transition.finished.catch(() => undefined);
        } finally {
            delete root.dataset.viewTransition;
        }
    }

    return { enabled, run };
}
