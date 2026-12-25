import { describe, expect, it } from 'vite-plus/test';
import { groupByMonth } from '@/lib/progressPhotos';
import type { ProgressPhoto } from '@/types/weight';

const photo = (
    id: number,
    takenOn: string,
    pose: ProgressPhoto['pose'],
): ProgressPhoto => ({
    id,
    takenOn,
    pose,
    width: 900,
    height: 1200,
    weightKg: null,
    waistCm: null,
});

describe('groupByMonth', () => {
    it('groups photos by month, newest first', () => {
        const front = photo(1, '2026-12-03', 'front');
        const side = photo(2, '2026-12-03', 'side');
        const old = photo(3, '2026-11-03', 'front');

        expect(groupByMonth([old, front, side])).toEqual([
            { month: '2026-12', photos: [front, side] },
            { month: '2026-11', photos: [old] },
        ]);
    });
});
