/** A block of a chat answer: a paragraph (shown with its line breaks) or a bulleted list. */
export type ChatBlock =
    | { kind: 'p'; text: string }
    | { kind: 'ul'; items: string[] };

const BULLET = /^\s*- /;

/**
 * Splits an answer into blocks for display as text (never as HTML): chunks are separated by blank lines; inside a
 * chunk, a run of lines starting with "- " becomes one list (the "- " removed) and the other lines join with "\n"
 * into a paragraph. Empty paragraphs and items are dropped.
 */
export function chatBlocks(text: string): ChatBlock[] {
    const blocks: ChatBlock[] = [];

    for (const chunk of text.replace(/\r\n?/g, '\n').split(/\n[ \t]*\n/)) {
        let lines: string[] = [];
        let items: string[] = [];

        const endParagraph = () => {
            const joined = lines.join('\n').trim();

            if (joined !== '') {
                blocks.push({ kind: 'p', text: joined });
            }

            lines = [];
        };

        const endList = () => {
            if (items.length > 0) {
                blocks.push({ kind: 'ul', items });
            }

            items = [];
        };

        for (const line of chunk.split('\n')) {
            if (BULLET.test(line)) {
                endParagraph();
                const item = line.replace(BULLET, '').trim();

                if (item !== '') {
                    items.push(item);
                }
            } else {
                endList();
                lines.push(line);
            }
        }

        endParagraph();
        endList();
    }

    return blocks;
}
