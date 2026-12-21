import { computed, ref, toValue } from 'vue';
import type { CSSProperties, MaybeRefOrGetter } from 'vue';
import { MOTION_MS, prefersReducedMotion } from '@/lib/motion';

export type DragState = 'idle' | 'dragging' | 'settling';

export type RubberBandOptions = {
    /** Dragging only works while this is true (e.g. below the md breakpoint). */
    enabled: MaybeRefOrGetter<boolean>;
    /** Called when a drag down passes the dismiss distance or is a fast flick. */
    onDismiss: () => void;
    /** Fraction of the finger's travel applied when pulling up past fully open. */
    resistance?: number;
    /** Largest upward displacement, in px. */
    maxOverscroll?: number;
    /** Share of the sheet's height a drag down must pass to close it. */
    dismissRatio?: number;
    /** Downward speed (px/ms) that closes the sheet once it has moved at least `flickDistance`. */
    flickVelocity?: number;
    /** Minimum drag (px) for a flick to count, so a jittery tap never closes the sheet. */
    flickDistance?: number;
};

type Sample = { y: number; t: number };

/**
 * Drag a bottom sheet by its handle with pointer events (touch, pen and mouse).
 *
 * Dragging up past fully open resists (travel x resistance, capped) and springs back on release; dragging down
 * follows the pointer, and past `dismissRatio` of the sheet's height or with a fast flick (after at least
 * `flickDistance`) it calls `onDismiss`
 * (the sheet's own exit animation then starts from where it was let go). Anything else springs back.
 * Bind `handlers` on the handle, and `style` plus `data-drag-state` (`state`) on the sheet.
 */
export function useRubberBand(options: RubberBandOptions) {
    const resistance = options.resistance ?? 0.2;
    const maxOverscroll = options.maxOverscroll ?? 32;
    const dismissRatio = options.dismissRatio ?? 0.3;
    const flickVelocity = options.flickVelocity ?? 0.5;
    const flickDistance = options.flickDistance ?? 24;

    const state = ref<DragState>('idle');
    const offset = ref(0);

    let pointerId: number | null = null;
    let startY = 0;
    let sheetHeight = 0;
    let samples: Sample[] = [];
    let settleTimer: number | undefined;

    function displacement(dy: number): number {
        return dy >= 0 ? dy : Math.max(-maxOverscroll, dy * resistance);
    }

    /** Downward speed over the last ~100 ms of the drag, px/ms. */
    function velocity(): number {
        const last = samples[samples.length - 1];
        const first =
            samples.find((sample) => last.t - sample.t <= 100) ?? last;
        const elapsed = last.t - first.t;

        return elapsed > 0 ? (last.y - first.y) / elapsed : 0;
    }

    function onPointerdown(event: PointerEvent): void {
        if (
            !toValue(options.enabled) ||
            (event.pointerType === 'mouse' && event.button !== 0)
        ) {
            return;
        }

        const handle = event.currentTarget as HTMLElement;
        const sheet = handle.closest<HTMLElement>(
            '[data-slot="sheet-content"]',
        );

        window.clearTimeout(settleTimer);
        handle.setPointerCapture(event.pointerId);
        pointerId = event.pointerId;
        startY = event.clientY;
        sheetHeight = sheet?.offsetHeight ?? window.innerHeight;
        samples = [{ y: event.clientY, t: event.timeStamp }];
        offset.value = 0;
        state.value = 'dragging';
    }

    function onPointermove(event: PointerEvent): void {
        if (event.pointerId !== pointerId) {
            return;
        }

        offset.value = displacement(event.clientY - startY);
        samples.push({ y: event.clientY, t: event.timeStamp });

        if (samples.length > 20) {
            samples = samples.slice(-20);
        }
    }

    function springBack(): void {
        offset.value = 0;

        if (prefersReducedMotion()) {
            state.value = 'idle';

            return;
        }

        state.value = 'settling';
        settleTimer = window.setTimeout(() => {
            state.value = 'idle';
        }, MOTION_MS.slow);
    }

    function onPointerup(event: PointerEvent): void {
        if (event.pointerId !== pointerId) {
            return;
        }

        pointerId = null;
        const dy = event.clientY - startY;

        if (
            dy > sheetHeight * dismissRatio ||
            (dy >= flickDistance && velocity() > flickVelocity)
        ) {
            // Keep the offset: the sheet leaves from where it was let go.
            state.value = 'idle';
            options.onDismiss();

            return;
        }

        springBack();
    }

    function onPointercancel(event: PointerEvent): void {
        if (event.pointerId !== pointerId) {
            return;
        }

        pointerId = null;
        springBack();
    }

    /** Back to rest without animating (call when the sheet opens again). */
    function reset(): void {
        window.clearTimeout(settleTimer);
        pointerId = null;
        offset.value = 0;
        state.value = 'idle';
    }

    const style = computed<CSSProperties>(() => {
        if (!toValue(options.enabled)) {
            return {};
        }

        return {
            transform:
                offset.value === 0
                    ? undefined
                    : `translateY(${offset.value}px)`,
            transition:
                state.value === 'dragging'
                    ? 'none'
                    : state.value === 'settling'
                      ? 'transform var(--motion-slow) var(--motion-spring)'
                      : undefined,
        };
    });

    return {
        state,
        offset,
        style,
        reset,
        handlers: {
            onPointerdown,
            onPointermove,
            onPointerup,
            onPointercancel,
        },
    };
}
