import { describe, expect, it } from 'vitest';
import { isQuietMinute, nudgeSilenced, quarterHours } from '@/lib/quietHours';

describe('nudgeSilenced', () => {
    it.each([
        ['23:00', '22:00', '07:00', true],
        ['06:30', '22:00', '07:00', false],
        ['07:00', '22:00', '07:00', false],
        ['21:00', '22:00', '07:00', false],
        ['22:00', '22:00', '07:00', true],
        ['20:00', null, null, false],
        ['13:15', '13:00', '16:00', true],
    ] as const)('%s with quiet %s-%s is %s', (time, from, until, expected) => {
        expect(nudgeSilenced(time, from, until, 120)).toBe(expected);
    });
});

describe('isQuietMinute', () => {
    it('handles spans across midnight and within a day', () => {
        expect(isQuietMinute(0, '22:00', '07:00')).toBe(true);
        expect(isQuietMinute(420, '22:00', '07:00')).toBe(false);
        expect(isQuietMinute(780, '13:00', '14:00')).toBe(true);
        expect(isQuietMinute(780, null, null)).toBe(false);
    });
});

describe('quarterHours', () => {
    it('lists the 96 quarter hours of a day', () => {
        const times = quarterHours('en');

        expect(times).toHaveLength(96);
        expect(times[0].value).toBe('00:00');
        expect(times[95].value).toBe('23:45');
    });
});
