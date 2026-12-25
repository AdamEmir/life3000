import { describe, expect, it } from 'vite-plus/test';
import {
    defaultComparePair,
    defaultPose,
    focusAfterDelete,
    groupByMonth,
    imageUrl,
    photosForPose,
    resolveComparePair,
} from '@/lib/progressPhotos';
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

describe('compare helpers', () => {
    const photos = [
        photo(1, '2026-12-03', 'front'),
        photo(2, '2026-10-03', 'front'),
        photo(3, '2026-11-03', 'front'),
        photo(4, '2026-12-03', 'side'),
    ];

    it('lists a pose oldest first', () => {
        expect(photosForPose(photos, 'front').map((p) => p.takenOn)).toEqual([
            '2026-10-03',
            '2026-11-03',
            '2026-12-03',
        ]);
    });

    it('compares the oldest and newest photo of a pose', () => {
        expect(
            defaultComparePair(photos, 'front')?.map((p) => p.takenOn),
        ).toEqual(['2026-10-03', '2026-12-03']);
    });

    it('returns null with fewer than two photos of the pose', () => {
        expect(defaultComparePair(photos, 'side')).toBeNull();
        expect(defaultComparePair(photos, 'back')).toBeNull();
    });

    it('keeps a chosen pair and falls back to the default when it is no longer valid', () => {
        const ids = (pair: ReturnType<typeof resolveComparePair>) =>
            pair?.map((p) => p.id);

        expect(ids(resolveComparePair(photos, 'front', 2, 3))).toEqual([2, 3]);
        expect(ids(resolveComparePair(photos, 'front', 99, 3))).toEqual([2, 1]);
        expect(ids(resolveComparePair(photos, 'front', 3, 3))).toEqual([2, 1]);
        expect(ids(resolveComparePair(photos, 'front', 4, 1))).toEqual([2, 1]);
        expect(resolveComparePair(photos, 'side', 4, 4)).toBeNull();
    });

    it('always puts the older photo first', () => {
        const ids = (pair: ReturnType<typeof resolveComparePair>) =>
            pair?.map((p) => p.id);

        expect(ids(resolveComparePair(photos, 'front', 1, 2))).toEqual([2, 1]);
        expect(ids(resolveComparePair(photos, 'front', 3, 2))).toEqual([2, 3]);
    });

    it('picks the first pose with two photos, else the first with any', () => {
        expect(defaultPose(photos)).toBe('front');
        expect(
            defaultPose([
                photo(1, '2026-12-03', 'side'),
                photo(2, '2026-12-03', 'back'),
            ]),
        ).toBe('side');
        expect(
            defaultPose([
                photo(1, '2026-12-03', 'front'),
                photo(2, '2026-12-01', 'back'),
                photo(3, '2026-12-02', 'back'),
            ]),
        ).toBe('back');
        expect(defaultPose([])).toBeNull();
    });
});

describe('focusAfterDelete', () => {
    const list = [
        photo(1, '2026-12-20', 'front'),
        photo(2, '2026-12-20', 'side'),
        photo(3, '2026-11-02', 'front'),
    ];

    it('picks the next tile of the same month', () => {
        expect(focusAfterDelete(list, 1)).toBe(2);
    });

    it('falls back to the first tile when the month has no next one', () => {
        expect(focusAfterDelete(list, 2)).toBe(1);
        expect(focusAfterDelete(list, 3)).toBe(1);
    });

    it('is null when nothing is left', () => {
        expect(
            focusAfterDelete([photo(1, '2026-12-20', 'front')], 1),
        ).toBeNull();
    });
});
