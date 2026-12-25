/** A CSS custom property of the page (a theme token), trimmed. */
export function cssColor(name: string): string {
    return getComputedStyle(document.documentElement)
        .getPropertyValue(name)
        .trim();
}

/** A #rrggbb colour at the given opacity (#rrggbbaa); any other colour is returned as it is. */
export function withAlpha(color: string, alpha: number): string {
    if (!/^#[0-9a-f]{6}$/i.test(color)) {
        return color;
    }

    return `${color}${Math.round(alpha * 255)
        .toString(16)
        .padStart(2, '0')}`;
}
