import { trans } from 'laravel-vue-i18n';
import { show } from '@/actions/App/Modules/Weight/Http/Controllers/ProgressPhotoImageController';
import type { PhotoPose, ProgressPhoto } from '@/types/weight';

/** Photos grouped by `YYYY-MM`, newest month first; the input order is kept inside a month. */
export function groupByMonth(
    photos: ProgressPhoto[],
): { month: string; photos: ProgressPhoto[] }[] {
    const groups = new Map<string, ProgressPhoto[]>();

    for (const photo of photos) {
        const month = photo.takenOn.slice(0, 7);
        groups.set(month, [...(groups.get(month) ?? []), photo]);
    }

    return [...groups.entries()]
        .sort(([a], [b]) => b.localeCompare(a))
        .map(([month, items]) => ({ month, photos: items }));
}

/**
 * The photo whose tile should take keyboard focus once `deletedId` is gone: the next tile in the grid when it is in
 * the same month, otherwise the first remaining tile; null when no photo is left (focus goes to "Add photo").
 */
export function focusAfterDelete(
    photos: ProgressPhoto[],
    deletedId: number,
): number | null {
    const tiles = groupByMonth(photos).flatMap((group) => group.photos);
    const index = tiles.findIndex((p) => p.id === deletedId);
    const rest = tiles.filter((p) => p.id !== deletedId);

    if (rest.length === 0) {
        return null;
    }

    const next = tiles[index + 1];

    if (
        index >= 0 &&
        next &&
        next.takenOn.slice(0, 7) === tiles[index].takenOn.slice(0, 7)
    ) {
        return next.id;
    }

    return rest[0].id;
}

/** The URL of a photo's image (`version` = ProgressPhoto.version), only ever built from the image route (never a storage path). */
export function imageUrl(
    id: number,
    size: 'thumb' | 'full',
    version: number,
): string {
    // `v` changes on a retake (same id), so the browser never reuses the old picture.
    return show.url(id, { query: { size, v: version } });
}

/** The translation key of each pose's label ("Back (pose)" because plain "Back" means the navigation button). */
export const POSE_LABELS: Record<PhotoPose, string> = {
    front: 'Front',
    side: 'Side',
    back: 'Back (pose)',
};

/** Every pose, in the order the page offers them. */
export const POSES: readonly PhotoPose[] = ['front', 'side', 'back'];

/** A pose's translated label in lower case, for use inside a sentence ("front", "back"). */
export function poseWord(pose: PhotoPose): string {
    return trans(POSE_LABELS[pose]).toLowerCase();
}

/** The photos of one pose, oldest first (ties by id). */
export function photosForPose(
    photos: ProgressPhoto[],
    pose: PhotoPose,
): ProgressPhoto[] {
    return photos
        .filter((photo) => photo.pose === pose)
        .sort((a, b) => a.takenOn.localeCompare(b.takenOn) || a.id - b.id);
}

/** The oldest and newest photo of a pose, or null with fewer than two. */
export function defaultComparePair(
    photos: ProgressPhoto[],
    pose: PhotoPose,
): [ProgressPhoto, ProgressPhoto] | null {
    const list = photosForPose(photos, pose);

    return list.length < 2 ? null : [list[0], list[list.length - 1]];
}

/**
 * The pair to show for a pose: the chosen `beforeId` / `afterId` while both still exist in that pose and differ,
 * otherwise (nothing chosen, or a photo was deleted or retaken into another pose) the default pair.
 */
export function resolveComparePair(
    photos: ProgressPhoto[],
    pose: PhotoPose,
    beforeId: number | null,
    afterId: number | null,
): [ProgressPhoto, ProgressPhoto] | null {
    const list = photosForPose(photos, pose);
    const before = list.find((photo) => photo.id === beforeId);
    const after = list.find((photo) => photo.id === afterId);

    if (before && after && before.id !== after.id) {
        // Before is always the older one, so a Before picked newer than After swaps the two.
        return list.indexOf(before) < list.indexOf(after)
            ? [before, after]
            : [after, before];
    }

    return defaultComparePair(photos, pose);
}

/** The pose to compare first: the first (front, side, back) with two or more photos, else the first with any. */
export function defaultPose(photos: ProgressPhoto[]): PhotoPose | null {
    const poses = POSES.filter((pose) =>
        photos.some((photo) => photo.pose === pose),
    );

    return (
        poses.find((pose) => photosForPose(photos, pose).length >= 2) ??
        poses[0] ??
        null
    );
}
