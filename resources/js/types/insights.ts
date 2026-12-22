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

/** As serialised by App\Modules\Insights\Data\ThisWeekData: the last complete week and its insight, if any. */
export type ThisWeek = {
    periodStart: string;
    periodEnd: string;
    insight: Insight | null;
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
 * As serialised by App\Modules\Insights\Data\InsightTeaserData: the insight card on Today. Without an insight the
 * status says why: `upcoming` (not written yet) or `too_few_days` (fewer than 3 logged days, so none is coming).
 */
export type InsightTeaser = {
    status: 'upcoming' | 'too_few_days' | GenerationStatus;
    headline: string | null;
    periodStart: string;
};
