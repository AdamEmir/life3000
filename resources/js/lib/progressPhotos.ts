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

/** The URL of a photo's image, only ever built from the image route (never a storage path). */
export function imageUrl(id: number, size: 'thumb' | 'full'): string {
    return show.url(id, { query: { size } });
}

/** The translation key of each pose's label ("Back (pose)" because plain "Back" means the navigation button). */
export const POSE_LABELS: Record<PhotoPose, string> = {
    front: 'Front',
    side: 'Side',
    back: 'Back (pose)',
};
