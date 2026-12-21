/** One chart point as serialised by App\Modules\Weight\Data\WeightPoint. */
export type WeightPoint = {
    /** Y-m-d */
    date: string;
    weightKg: number;
    average7d: number;
};

/** One logged entry (decimal columns arrive as strings, e.g. "72.40"). */
export type WeightEntry = {
    id: number;
    measured_on: string;
    weight_kg: string;
    body_fat_pct: string | null;
    note: string | null;
};

export type WeightRange = '1m' | '3m' | '1y' | 'all';

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type LatestWeight = { date: string; weight_kg: number };
