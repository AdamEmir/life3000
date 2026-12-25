import { describe, expect, it } from 'vitest';
import { addDays, weekStrip } from '@/lib/week';

describe('addDays', () => {
    it('moves across month and year ends without a timezone shift', () => {
        expect(addDays('2026-12-31', 1)).toBe('2027-01-01');
        expect(addDays('2026-03-01', -1)).toBe('2026-02-28');
        expect(addDays('2024-03-01', -1)).toBe('2024-02-29');
    });
});

describe('weekStrip', () => {
    it('shows Monday to Sunday of the shown day, marking it and today', () => {
        const strip = weekStrip('2026-12-22', '2026-12-23');

        expect(strip.days.map((d) => d.date)).toEqual([
            '2026-12-21',
            '2026-12-22',
            '2026-12-23',
            '2026-12-24',
            '2026-12-25',
            '2026-12-26',
            '2026-12-27',
        ]);
        expect(strip.days.find((d) => d.selected)?.date).toBe('2026-12-22');
        expect(strip.days.find((d) => d.today)?.date).toBe('2026-12-23');
    });

    it('starts the week on Monday when the shown day is a Sunday', () => {
        expect(weekStrip('2026-12-27', '2026-12-27').days[0].date).toBe(
            '2026-12-21',
        );
    });

    it('lets only days up to today be opened', () => {
        const open = weekStrip('2026-12-23', '2026-12-23').days.map(
            (d) => d.openable,
        );

        expect(open).toEqual([true, true, true, false, false, false, false]);
    });

    it('steps a week back and forward, never past today', () => {
        expect(weekStrip('2026-12-16', '2026-12-23')).toMatchObject({
            previousWeek: '2026-12-09',
            nextWeek: '2026-12-23',
        });
        expect(weekStrip('2026-12-09', '2026-12-23').nextWeek).toBe(
            '2026-12-16',
        );
        expect(weekStrip('2026-12-21', '2026-12-23').nextWeek).toBeNull();
    });

    it('never opens a day before the first day the app accepts', () => {
        // 2000-01-01 was a Saturday: its week starts on 1999-12-27.
        const strip = weekStrip('2000-01-01', '2026-12-23');

        expect(strip.days[0].date).toBe('1999-12-27');
        expect(strip.days.filter((d) => d.openable).map((d) => d.date)).toEqual(
            ['2000-01-01', '2000-01-02'],
        );
        expect(strip.previousWeek).toBeNull();
        expect(weekStrip('2000-01-05', '2026-12-23').previousWeek).toBe(
            '2000-01-01',
        );
    });
});

describe('weekStrip logged days', () => {
    it('marks logged days', () => {
        const strip = weekStrip('2026-12-25', '2026-12-25', ['2026-12-21']);

        expect(strip.days[0].logged).toBe(true);
        expect(strip.days[4].logged).toBe(false);
        expect(
            weekStrip('2026-12-25', '2026-12-25').days.every((d) => !d.logged),
        ).toBe(true);
    });
});
