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

export type GoalStatus =
    | 'no_goal'
    | 'not_enough_data'
    | 'reached'
    | 'steady'
    | 'away'
    | 'on_track'
    | 'far';

/** As serialised by App\Modules\Weight\Data\GoalEstimate. */
export type GoalEstimate = {
    status: GoalStatus;
    goalKg: number | null;
    /** Y-m-d, only when on_track */
    date: string | null;
    weeklyKg: number | null;
    tooFast: boolean;
};

export type MeasurementSite =
    | 'waist'
    | 'hip'
    | 'chest'
    | 'arm'
    | 'neck'
    | 'thigh';

/** One day's measurements as serialised by App\Modules\Weight\Data\BodyMeasurementData. */
export type BodyMeasurement = {
    id: number;
    /** Y-m-d */
    measuredOn: string;
    waistCm: number | null;
    hipCm: number | null;
    chestCm: number | null;
    armCm: number | null;
    neckCm: number | null;
    thighCm: number | null;
    note: string | null;
};

/** As serialised by App\Modules\Weight\Data\SitePoint. */
export type SitePoint = {
    /** Y-m-d */
    date: string;
    cm: number;
};

/** As serialised by App\Modules\Weight\Data\SiteSummary. */
export type SiteSummary = {
    site: MeasurementSite;
    latestCm: number;
    /** Y-m-d */
    latestOn: string;
    /** Last minus first in the range; null with a single value. */
    changeCm: number | null;
    points: SitePoint[];
};

export type WaistHeightBand = 'low' | 'healthy' | 'increased' | 'high';

/** As serialised by App\Modules\Weight\Data\WaistToHeight. */
export type WaistToHeight = {
    ratio: number;
    band: WaistHeightBand;
    waistCm: number;
    /** Y-m-d */
    measuredOn: string;
};

export type PhotoPose = 'front' | 'side' | 'back';

/** One progress photo as serialised by App\Modules\Weight\Data\ProgressPhotoData; never a file path. */
export type ProgressPhoto = {
    id: number;
    /** Y-m-d */
    takenOn: string;
    pose: PhotoPose;
    /** Full-size pixels: reserve the tile's aspect ratio. */
    width: number;
    height: number;
    /** Unix timestamp of the last change; a retake keeps the id, so it goes into the image URL. */
    version: number;
    /** Nearest within 3 days, else null. */
    weightKg: number | null;
    waistCm: number | null;
};
