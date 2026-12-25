import { describe, expect, it } from 'vitest';
import { splitAroundLink } from '@/lib/sentenceParts';

describe('splitAroundLink', () => {
    it('splits around the marker in the middle', () => {
        expect(splitAroundLink('Add in \u0000 to see.')).toEqual([
            'Add in ',
            ' to see.',
        ]);
    });

    it('handles the marker at the start and the end', () => {
        expect(splitAroundLink('\u0000 first')).toEqual(['', ' first']);
        expect(splitAroundLink('last \u0000')).toEqual(['last ', '']);
    });

    it('keeps the whole sentence, link after it, when the marker is missing', () => {
        expect(splitAroundLink('Add your height.')).toEqual([
            'Add your height. ',
            '',
        ]);
    });
});
