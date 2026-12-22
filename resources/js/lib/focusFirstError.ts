import { nextTick } from 'vue';

/**
 * Moves focus to the first error inside root (DOM order), after Vue has rendered the errors, and scrolls it into
 * view. A target is a field marked aria-invalid="true", or a form-level message with no field of its own, which
 * carries tabindex="-1" and data-error-focus. Returns whether anything was focused.
 */
export async function focusFirstError(
    root: HTMLElement | null | undefined,
): Promise<boolean> {
    await nextTick();

    if (!(root instanceof Element)) {
        return false;
    }

    const target = root.querySelector<HTMLElement>(
        '[aria-invalid="true"], [data-error-focus]',
    );

    if (!target) {
        return false;
    }

    target.focus({ preventScroll: false });

    return true;
}
