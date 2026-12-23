import { describe, expect, it } from 'vite-plus/test';
import { chatBlocks } from '@/lib/chatText';

describe('chatBlocks', () => {
    it('gives nothing for an empty or blank answer', () => {
        expect(chatBlocks('')).toEqual([]);
        expect(chatBlocks('   \n \n\t\n')).toEqual([]);
    });

    it('splits paragraphs on blank lines and keeps single line breaks', () => {
        expect(chatBlocks('First line\nsame paragraph\n\nSecond')).toEqual([
            { kind: 'p', text: 'First line\nsame paragraph' },
            { kind: 'p', text: 'Second' },
        ]);
    });

    it('treats a line of spaces or tabs as a blank line', () => {
        expect(chatBlocks('One\n \t \nTwo')).toEqual([
            { kind: 'p', text: 'One' },
            { kind: 'p', text: 'Two' },
        ]);
    });

    it('reads Windows and old Mac line endings', () => {
        expect(chatBlocks('One\r\n\r\nTwo\rstill two')).toEqual([
            { kind: 'p', text: 'One' },
            { kind: 'p', text: 'Two\nstill two' },
        ]);
    });

    it('turns a run of "- " lines into one list without the dashes', () => {
        expect(
            chatBlocks('Try this:\n- Add eggs\n  - Pick fish\nThat helps.'),
        ).toEqual([
            { kind: 'p', text: 'Try this:' },
            { kind: 'ul', items: ['Add eggs', 'Pick fish'] },
            { kind: 'p', text: 'That helps.' },
        ]);
    });

    it('starts a new list after a blank line', () => {
        expect(chatBlocks('- a\n\n- b')).toEqual([
            { kind: 'ul', items: ['a'] },
            { kind: 'ul', items: ['b'] },
        ]);
    });

    it('drops empty items and keeps a dash without a space as text', () => {
        expect(chatBlocks('- \n-   \n- kept\n-not a bullet\n-5 kg')).toEqual([
            { kind: 'ul', items: ['kept'] },
            { kind: 'p', text: '-not a bullet\n-5 kg' },
        ]);
        expect(chatBlocks('- ')).toEqual([]);
    });

    it('never reads markup, so HTML stays plain text', () => {
        expect(chatBlocks('<b>hi</b>\n- <script>x</script>')).toEqual([
            { kind: 'p', text: '<b>hi</b>' },
            { kind: 'ul', items: ['<script>x</script>'] },
        ]);
    });
});
