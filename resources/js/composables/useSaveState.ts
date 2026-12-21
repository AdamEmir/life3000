import { onBeforeUnmount, ref } from 'vue';
import { MOTION_MS } from '@/lib/motion';

export type SaveState = 'idle' | 'saving' | 'saved';

/**
 * Drives a Save button's icon: idle -> saving (spinner) -> saved (check for ~1 s) -> idle.
 *
 * Wire it to a form's visit events: `@start="save.start" @success="save.succeed" @finish="save.finish"`. Lives in
 * the page, so it survives a form that is re-keyed after the save.
 */
export function useSaveState() {
    const state = ref<SaveState>('idle');
    let timer: number | undefined;

    function start(): void {
        window.clearTimeout(timer);
        state.value = 'saving';
    }

    function succeed(): void {
        window.clearTimeout(timer);
        state.value = 'saved';
        timer = window.setTimeout(() => {
            state.value = 'idle';
        }, MOTION_MS.savedCheck);
    }

    /** Called on every finish; a visit that did not succeed (422, network, cancel) goes back to idle. */
    function finish(): void {
        if (state.value === 'saving') {
            state.value = 'idle';
        }
    }

    onBeforeUnmount(() => window.clearTimeout(timer));

    return { state, start, succeed, finish };
}
