/**
 * Motion durations in ms that JS needs, mirroring the CSS tokens in resources/css/motion.css (for timers and canvas drawing,
 * which cannot read a CSS variable cheaply). Change both together.
 */
export const MOTION_MS = {
    slow: 250,
    pulse: 400,
    reveal: 500,
    /** How long a Save button shows its check after a successful save. */
    savedCheck: 1000,
    /** How long the static pulse ring stays under prefers-reduced-motion. */
    staticPulse: 1000,
} as const;

/** True when the user asked the OS for reduced motion (false on the server). */
export function prefersReducedMotion(): boolean {
    return (
        typeof window !== 'undefined' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

/** The ease-out curve of --motion-ease-out, approximated for JS-driven animation (canvas). */
export function easeOut(t: number): number {
    return 1 - Math.pow(1 - t, 3);
}
