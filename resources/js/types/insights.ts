/** What an observation is about (App\Modules\Llm\Data\WeeklyInsightBody::AREAS). */
export type InsightArea = 'food' | 'weight' | 'car' | 'general';

/** Where a weekly insight or a chat answer is (App\Modules\Insights\Enums\GenerationStatus). */
export type GenerationStatus = 'pending' | 'ready' | 'failed';

export type InsightObservation = { area: InsightArea; text: string };

/**
 * As serialised by App\Modules\Insights\Data\InsightData: a weekly insight. Dates are Y-m-d (Monday to Sunday);
 * the headline, observations and suggestion are only set when ready. The text is the model's: show it as text.
 */
export type Insight = {
    id: number;
    periodStart: string;
    periodEnd: string;
    status: GenerationStatus;
    headline: string | null;
    observations: InsightObservation[];
    suggestion: string | null;
};

/**
 * Why a week has no insight (App\Modules\Insights\Enums\UnwrittenWeek): not written yet, or fewer logged days than
 * `minLoggedDays`, so none is coming.
 */
export type UnwrittenWeek = 'upcoming' | 'too_few_days';

/**
 * As serialised by App\Modules\Insights\Data\ThisWeekData: the last complete week and its insight, if any;
 * `status` says why there is none (null when there is one).
 */
export type ThisWeek = {
    periodStart: string;
    periodEnd: string;
    insight: Insight | null;
    status: UnwrittenWeek | null;
    /** The fewest logged days a week needs for an insight (insights.min_logged_days). */
    minLoggedDays: number;
};

/**
 * As serialised by App\Modules\Insights\Data\ChatMessageData. `content` is null while an answer is pending or after
 * it failed. The text is shown as text only.
 */
export type ChatMessage = {
    id: number;
    role: 'user' | 'assistant';
    content: string | null;
    status: GenerationStatus;
};

/**
 * As serialised by App\Modules\Insights\Data\InsightTeaserData: the insight card on Today. Its status
 * (App\Modules\Insights\Enums\InsightTeaserStatus) is the insight's own, or without one why there is none.
 */
export type InsightTeaser = {
    status: UnwrittenWeek | GenerationStatus;
    headline: string | null;
    periodStart: string;
    /** The fewest logged days a week needs for an insight (insights.min_logged_days). */
    minLoggedDays: number;
};
