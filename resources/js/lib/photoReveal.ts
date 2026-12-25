/** How long revealed photos stay shown without a tap or key press. */
export const IDLE_MS = 60_000;

export interface PhotoReveal {
    /** Shows one photo and (re)starts the idle clock. */
    reveal(id: number): void;
    isRevealed(id: number): boolean;
    /** A tap or key press: restarts the idle clock while something is revealed. */
    activity(): void;
    /** Hides every photo at once. */
    hideAll(): void;
    /** Stops the idle clock; call when the page goes away. */
    dispose(): void;
}

/**
 * Tracks which progress photos are shown while "hide until tapped" is on. Everything hides again after `idleMs`
 * without activity; `onChange` gets a fresh set of the revealed ids on every change.
 */
export function createPhotoReveal(
    onChange: (revealed: ReadonlySet<number>) => void,
    idleMs = IDLE_MS,
): PhotoReveal {
    let revealed = new Set<number>();
    let timer: ReturnType<typeof setTimeout> | undefined;

    function stop() {
        clearTimeout(timer);
        timer = undefined;
    }

    function start() {
        stop();
        timer = setTimeout(hideAll, idleMs);
    }

    function hideAll() {
        stop();

        if (revealed.size === 0) {
            return;
        }

        revealed = new Set();
        onChange(revealed);
    }

    return {
        reveal(id) {
            revealed = new Set(revealed).add(id);
            onChange(revealed);
            start();
        },
        isRevealed: (id) => revealed.has(id),
        activity() {
            if (revealed.size > 0) {
                start();
            }
        },
        hideAll,
        dispose: stop,
    };
}
