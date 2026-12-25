/** The bell badge text: nothing at 0, the number up to 9, "9+" above. */
export function badgeText(count: number): string {
    if (count <= 0) {
        return '';
    }

    return count > 9 ? '9+' : String(count);
}

/**
 * A same-site path: one leading slash, not "//host" or "/\host", and no control or whitespace character anywhere
 * (browsers strip tabs and newlines, so "/\t/host" would become "//host"). Anything else is shown without a link.
 */
export function isSitePath(url: string | null): url is string {
    return url !== null && /^\/(?![/\\])/.test(url) && !/[\s\p{Cc}]/u.test(url);
}
