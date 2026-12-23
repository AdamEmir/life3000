/** What a draft estimates (App\Modules\Llm\Enums\LlmTask). */
export type LlmTask =
    | 'meal_text'
    | 'meal_photo'
    | 'refine_meal'
    | 'service_receipt';

/** Where a draft is (App\Modules\Llm\Enums\LlmDraftStatus). */
export type LlmDraftStatus = 'pending' | 'ready' | 'failed';

/**
 * As serialised by App\Modules\Llm\Data\LlmDraftData: the polled state of an AI estimate. `result` is set when ready;
 * `error` (an LlmFailure value) and `message` (already translated) when failed. Never depend on the order of
 * `result`'s keys, and read its numbers as numbers (`120.0` may arrive as `120`).
 */
export type LlmDraft<T> = {
    id: number;
    task: LlmTask;
    status: LlmDraftStatus;
    error: string | null;
    message: string | null;
    result: T | null;
};

/**
 * The portion the model assumed for a food and one line on how each number was reached
 * (App\Modules\Llm\Data\FoodReasoning). Lines are null when the model gave none; `scale` is the portion
 * multiplier the user applied since (1 = the amounts the notes describe).
 */
export type FoodReasoning = {
    portion: string | null;
    /** The serving size the model assumed, in grams; its suggestion, never typed by the user. */
    grams?: number | null;
    kcal: string | null;
    protein: string | null;
    carbs: string | null;
    fat: string | null;
    sugar?: string | null;
    addedSugar?: string | null;
    fibre?: string | null;
    sodium?: string | null;
    scale: number;
};

/** One food the model estimated (App\Modules\Llm\Data\FoodEstimate), clamped to the meal ranges. */
export type FoodEstimate = {
    name: string;
    quantity: number;
    unit: string | null;
    /** Total for the quantity. */
    kcal: number;
    proteinG: number;
    carbsG: number;
    fatG: number;
    /** Sugar, added sugar and fibre in grams and sodium in mg; null when the model could not tell. */
    sugarG: number | null;
    addedSugarG: number | null;
    fibreG: number | null;
    sodiumMg: number | null;
    /** 0–1; null when the model gave none. */
    confidence: number | null;
    /** The portion assumed and how each number was reached; null when the model gave none. */
    reasoning: FoodReasoning | null;
};

/** A meal estimate (App\Modules\Llm\Data\MealEstimate). */
export type MealEstimate = { foods: FoodEstimate[] };

/** One service line of a receipt (App\Modules\Llm\Data\ReceiptItemEstimate); `serviceKey` is a catalogue key. */
export type ReceiptItemEstimate = { serviceKey: string; cost: number | null };

/** A workshop receipt estimate (App\Modules\Llm\Data\ReceiptEstimate); out-of-range numbers are null. */
export type ReceiptEstimate = {
    /** Y-m-d */
    servicedOn: string | null;
    odometerKm: number | null;
    workshop: string | null;
    totalCost: number | null;
    notes: string | null;
    items: ReceiptItemEstimate[];
};
