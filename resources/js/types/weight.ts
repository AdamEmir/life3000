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

/** Laravel's paginator envelope (its own snake_case keys); only the rows are camelCase DTOs. */
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

/** As serialised by App\Modules\Weight\Data\LatestWeight. */
export type LatestWeight = { date: string; weightKg: number };
