import { MOTION_MS, prefersReducedMotion } from '@/lib/motion';

const timers = new WeakMap<Element, number>();

/**
 * Pulse an element once to confirm a save: scale 1 -> 1.03 -> 1 plus a primary ring that fades (400 ms).
 *
 * Sets `data-pulse="active"` for the length of the pulse (`"static"`, a plain ring for ~1 s, under reduced motion)
 * and counts pulses in `data-pulsed`, so a browser test can assert it afterwards. A big element can soften the scale
 * with the `--pulse-scale` custom property.
 */
export function pulse(element: Element | null | undefined): void {
    if (!(element instanceof HTMLElement)) {
        return;
    }

    const reduced = prefersReducedMotion();

    window.clearTimeout(timers.get(element));
    element.removeAttribute('data-pulse');
    // Read layout so a pulse that is still running restarts from the beginning.
    element.getBoundingClientRect();
    element.setAttribute('data-pulse', reduced ? 'static' : 'active');
    element.dataset.pulsed = String(Number(element.dataset.pulsed ?? 0) + 1);

    timers.set(
        element,
        window.setTimeout(
            () => element.removeAttribute('data-pulse'),
            reduced ? MOTION_MS.staticPulse : MOTION_MS.pulse,
        ),
    );
}
