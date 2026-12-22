/** One chart point as serialised by App\Modules\Weight\Data\WeightPoint. */
export type WeightPoint = {
    /** Y-m-d */
    date: string;
    weightKg: number;
    average7d: number;
};

/** One logged entry as serialised by App\Modules\Weight\Data\WeightEntryData. */
export type WeightEntry = {
    id: number;
    /** Y-m-d */
    measuredOn: string;
    weightKg: number;
    bodyFatPct: number | null;
    note: string | null;
};

export type WeightRange = '1m' | '3m' | '1y' | 'all';

export type { Paginated } from './pagination';

/** As serialised by App\Modules\Weight\Data\LatestWeight. */
export type LatestWeight = { date: string; weightKg: number };
