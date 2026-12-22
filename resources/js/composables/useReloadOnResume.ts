import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, watch } from 'vue';

/**
 * Fetch the page's props again when the app is brought back to the foreground (a PWA left open overnight still shows
 * yesterday as "today"). `blocked` holds the reload back while it would disturb the user (an open sheet with typed
 * input); a held-back reload runs as soon as `blocked` turns false.
 */
export function useReloadOnResume(blocked: () => boolean = () => false) {
    let pending = false;

    function reload() {
        pending = false;
        // Prefetched copies of other days were made before the day changed.
        router.flushAll();
        router.reload();
    }

    function onVisibilityChange() {
        if (document.visibilityState !== 'visible') {
            return;
        }

        if (blocked()) {
            pending = true;

            return;
        }

        reload();
    }

    onMounted(() =>
        document.addEventListener('visibilitychange', onVisibilityChange),
    );
    onBeforeUnmount(() =>
        document.removeEventListener('visibilitychange', onVisibilityChange),
    );

    watch(blocked, (isBlocked) => {
        if (!isBlocked && pending) {
            reload();
        }
    });
}
