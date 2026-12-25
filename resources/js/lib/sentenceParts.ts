/**
 * Split a translated sentence around the marker that stands for an inline link, returning the text before and after
 * it. Without a marker (a translation that dropped it) the whole sentence comes first and the link follows it, so no
 * text is lost.
 */
export function splitAroundLink(
    sentence: string,
    marker = '\u0000',
): [string, string] {
    const at = sentence.indexOf(marker);

    if (at === -1) {
        return [`${sentence} `, ''];
    }

    return [sentence.slice(0, at), sentence.slice(at + marker.length)];
}
