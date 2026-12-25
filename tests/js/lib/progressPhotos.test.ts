import { describe, expect, it } from 'vite-plus/test';
import { groupByMonth, imageUrl } from '@/lib/progressPhotos';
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
    version: 1,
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

describe('imageUrl', () => {
    it('builds the image route with the size and the version', () => {
        expect(imageUrl(7, 'thumb', 1766635200)).toBe(
            '/weight/photos/7/image?size=thumb&v=1766635200',
        );
        expect(imageUrl(7, 'full', 3)).toContain('size=full&v=3');
    });
});
