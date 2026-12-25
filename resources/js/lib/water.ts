import type { WaterDay } from '@/types/water';

/** Millilitres in one glass (App\Modules\Water\Models\WaterLog::GLASS_ML). */
export const GLASS_ML = 250;

/** Most glasses on one day (WaterLog::MAX_PER_DAY). */
export const MAX_GLASSES = 40;

/** The day after adding (+1) or removing (-1) a glass: clamped to 0-40, ml = glasses x 250. */
export function waterAfter(water: WaterDay, delta: 1 | -1): WaterDay {
    const glasses = Math.min(MAX_GLASSES, Math.max(0, water.glasses + delta));

    return { ...water, glasses, ml: glasses * GLASS_ML };
}
