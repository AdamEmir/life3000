import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    formText,
    optimisticWeightProps,
    parseDecimal,
} from '@/lib/weightOptimistic';
import type { WeightPageProps } from '@/lib/weightOptimistic';
import type { WeightEntry } from '@/types/weight';

const NOW = new Date('2026-12-22T08:00:00Z');

function entry(id: number, measuredOn: string, weightKg: number): WeightEntry {
    return { id, measuredOn, weightKg, bodyFatPct: null, note: null };
}

function page(
    rows: WeightEntry[],
    currentPage = 1,
    nextPageUrl: string | null = null,
): WeightPageProps {
    return {
        entries: {
            data: rows,
            current_page: currentPage,
            last_page: nextPageUrl === null ? currentPage : currentPage + 1,
            total: rows.length,
            prev_page_url: currentPage > 1 ? '/weight?page=1' : null,
            next_page_url: nextPageUrl,
        },
        latest:
            rows.length > 0
                ? { date: rows[0].measuredOn, weightKg: rows[0].weightKg }
                : null,
        today: '2026-12-22',
    };
}

const PAGE_ONE = page([
    entry(3, '2026-12-20', 80.4),
    entry(2, '2026-12-18', 80.8),
    entry(1, '2026-12-15', 81.2),
]);

beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(NOW);
});

afterEach(() => {
    vi.useRealTimers();
});

describe('formText', () => {
    it('trims strings, keeps numbers and gives "" for anything else', () => {
        expect(formText('  72.5 ')).toBe('72.5');
        expect(formText(72.5)).toBe('72.5');
        expect(formText(0)).toBe('0');
        expect(formText(null)).toBe('');
        expect(formText(undefined)).toBe('');
        expect(formText(true)).toBe('');
        expect(formText(['72'])).toBe('');
    });
});

describe('parseDecimal (weight form)', () => {
    it('reads a dot or a decimal comma', () => {
        expect(parseDecimal('72.5')).toBe(72.5);
        expect(parseDecimal('72,5')).toBe(72.5);
        expect(parseDecimal(' 80 ')).toBe(80);
        expect(parseDecimal(0)).toBe(0);
        expect(parseDecimal(72.5)).toBe(72.5);
    });

    it('is null for empty, negative or anything that is not a plain number', () => {
        for (const value of [
            '',
            '   ',
            '-72',
            '72.',
            '.5',
            '72,5,1',
            '1e2',
            'abc',
            null,
            undefined,
        ]) {
            expect(parseDecimal(value), String(value)).toBeNull();
        }
    });
});

describe('optimisticWeightProps', () => {
    it('adds a new day in date order and makes it the latest on page 1', () => {
        const result = optimisticWeightProps(
            PAGE_ONE,
            {
                measured_on: '2026-12-22',
                weight_kg: '80,1',
                body_fat_pct: '',
                note: '  felt good ',
            },
            null,
        );

        expect(result?.entries?.data.map((row) => row.measuredOn)).toEqual([
            '2026-12-22',
            '2026-12-20',
            '2026-12-18',
            '2026-12-15',
        ]);
        expect(result?.entries?.data[0]).toEqual({
            id: -NOW.getTime(),
            measuredOn: '2026-12-22',
            weightKg: 80.1,
            bodyFatPct: null,
            note: 'felt good',
        });
        expect(result?.latest).toEqual({ date: '2026-12-22', weightKg: 80.1 });
    });

    it('slots an older day between the rows without changing the latest', () => {
        const result = optimisticWeightProps(
            PAGE_ONE,
            { measured_on: '2026-12-17', weight_kg: '81' },
            null,
        );

        expect(result?.entries?.data.map((row) => row.measuredOn)).toEqual([
            '2026-12-20',
            '2026-12-18',
            '2026-12-17',
            '2026-12-15',
        ]);
        expect(result?.latest).toEqual({ date: '2026-12-20', weightKg: 80.4 });
    });

    it('replaces the row of the same day instead of adding one', () => {
        const result = optimisticWeightProps(
            PAGE_ONE,
            {
                measured_on: '2026-12-18',
                weight_kg: '79.9',
                body_fat_pct: '22,5',
                note: '',
            },
            null,
        );

        expect(result?.entries?.data).toHaveLength(3);
        expect(result?.entries?.data[1]).toEqual({
            id: 2,
            measuredOn: '2026-12-18',
            weightKg: 79.9,
            bodyFatPct: 22.5,
            note: null,
        });
    });

    it('never changes the page props it was given', () => {
        const before = structuredClone(PAGE_ONE);

        optimisticWeightProps(
            PAGE_ONE,
            { measured_on: '2026-12-18', weight_kg: '70' },
            null,
        );
        optimisticWeightProps(
            PAGE_ONE,
            { measured_on: '2026-12-21', weight_kg: '70' },
            3,
        );

        expect(PAGE_ONE).toEqual(before);
    });

    it('adds the first entry to an empty page 1', () => {
        const result = optimisticWeightProps(
            page([]),
            { measured_on: '2026-12-01', weight_kg: 75 },
            null,
        );

        expect(result?.entries?.data).toHaveLength(1);
        expect(result?.latest).toEqual({ date: '2026-12-01', weightKg: 75 });
    });

    it('leaves out a date that belongs on a later page', () => {
        const first = page(PAGE_ONE.entries.data, 1, '/weight?page=2');
        const result = optimisticWeightProps(
            first,
            { measured_on: '2026-11-01', weight_kg: '82' },
            null,
        );

        expect(result?.entries?.data.map((row) => row.id)).toEqual([3, 2, 1]);
        expect(result?.latest).toEqual({ date: '2026-12-20', weightKg: 80.4 });
    });

    it('leaves out a date newer than page 2, but still updates the latest', () => {
        const second = {
            ...page(
                [entry(5, '2026-11-10', 83), entry(4, '2026-11-01', 84)],
                2,
            ),
            latest: { date: '2026-12-20', weightKg: 80.4 },
        };
        const result = optimisticWeightProps(
            second,
            { measured_on: '2026-12-21', weight_kg: '80' },
            null,
        );

        expect(result?.entries?.data.map((row) => row.id)).toEqual([5, 4]);
        expect(result?.latest).toEqual({ date: '2026-12-21', weightKg: 80 });
    });

    it('keeps the latest when an older day is added on page 2', () => {
        const second = {
            ...page(
                [entry(5, '2026-11-10', 83), entry(4, '2026-11-01', 84)],
                2,
            ),
            latest: { date: '2026-12-20', weightKg: 80.4 },
        };
        const result = optimisticWeightProps(
            second,
            { measured_on: '2026-11-05', weight_kg: '83.5' },
            null,
        );

        expect(result?.entries?.data.map((row) => row.measuredOn)).toEqual([
            '2026-11-10',
            '2026-11-05',
            '2026-11-01',
        ]);
        expect(result?.latest).toEqual({ date: '2026-12-20', weightKg: 80.4 });
    });

    it('edits a row and re-sorts it, taking the latest from the new newest row', () => {
        const result = optimisticWeightProps(
            PAGE_ONE,
            { measured_on: '2026-12-16', weight_kg: '80.5' },
            3,
        );

        expect(result?.entries?.data.map((row) => row.id)).toEqual([2, 3, 1]);
        expect(result?.latest).toEqual({ date: '2026-12-18', weightKg: 80.8 });
    });

    it('refuses an edit onto a date another row has, or of a row not on the page', () => {
        expect(
            optimisticWeightProps(
                PAGE_ONE,
                { measured_on: '2026-12-18', weight_kg: '80' },
                3,
            ),
        ).toBeUndefined();
        expect(
            optimisticWeightProps(
                PAGE_ONE,
                { measured_on: '2026-12-19', weight_kg: '80' },
                99,
            ),
        ).toBeUndefined();
    });

    it('allows an edit that keeps its own date', () => {
        const result = optimisticWeightProps(
            PAGE_ONE,
            { measured_on: '2026-12-20', weight_kg: '80.2' },
            3,
        );

        expect(result?.latest).toEqual({ date: '2026-12-20', weightKg: 80.2 });
    });

    it('accepts the limits the server accepts: 20 and 400 kg, 2 and 75 % body fat, today', () => {
        for (const data of [
            { measured_on: '2026-12-22', weight_kg: '20' },
            { measured_on: '2026-12-22', weight_kg: '400' },
            { measured_on: '2026-12-22', weight_kg: '80', body_fat_pct: '2' },
            { measured_on: '2026-12-22', weight_kg: '80', body_fat_pct: '75' },
        ]) {
            expect(
                optimisticWeightProps(PAGE_ONE, data, null),
                JSON.stringify(data),
            ).toBeDefined();
        }
    });

    it('makes no optimistic change for input the server refuses', () => {
        for (const data of [
            { measured_on: '2026-12-22', weight_kg: '19.9' },
            { measured_on: '2026-12-22', weight_kg: '400.1' },
            { measured_on: '2026-12-22', weight_kg: '0' },
            { measured_on: '2026-12-22', weight_kg: '-80' },
            { measured_on: '2026-12-22', weight_kg: '' },
            { measured_on: '2026-12-22' },
            { measured_on: '2026-12-22', weight_kg: '80', body_fat_pct: '1.9' },
            {
                measured_on: '2026-12-22',
                weight_kg: '80',
                body_fat_pct: '75.1',
            },
            {
                measured_on: '2026-12-22',
                weight_kg: '80',
                body_fat_pct: 'lots',
            },
            { measured_on: '2026-12-23', weight_kg: '80' },
            { measured_on: '', weight_kg: '80' },
            { measured_on: '22/12/2026', weight_kg: '80' },
            { weight_kg: '80' },
        ]) {
            expect(
                optimisticWeightProps(PAGE_ONE, data, null),
                JSON.stringify(data),
            ).toBeUndefined();
        }
    });
});
