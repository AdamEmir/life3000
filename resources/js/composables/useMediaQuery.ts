import { onBeforeUnmount, onMounted, ref } from 'vue';
import type { Ref } from 'vue';

/**
 * Reactive `window.matchMedia(query).matches`.
 *
 * `false` on the server and until mounted, then it follows the query live.
 */
export function useMediaQuery(query: string): Ref<boolean> {
    const matches = ref(false);
    let list: MediaQueryList | null = null;

    const update = (event: MediaQueryListEvent | MediaQueryList) => {
        matches.value = event.matches;
    };

    onMounted(() => {
        list = window.matchMedia(query);
        update(list);
        list.addEventListener('change', update);
    });

    onBeforeUnmount(() => list?.removeEventListener('change', update));

    return matches;
}
