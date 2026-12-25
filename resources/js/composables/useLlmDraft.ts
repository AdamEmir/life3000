import type { UrlMethodPair } from '@inertiajs/core';
import { useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { onBeforeUnmount, ref } from 'vue';
import type { Ref } from 'vue';
import LlmDraftController from '@/actions/App/Modules/Llm/Http/Controllers/LlmDraftController';
import type { LlmDraft } from '@/types/llm';

/** Where an AI estimate is, as the page shows it. */
export type LlmPhase = 'idle' | 'estimating' | 'ready' | 'failed';

export type UseLlmDraftReturn<T> = {
    phase: Ref<LlmPhase>;
    /** The draft as last seen (its `result` is set once ready). */
    draft: Ref<LlmDraft<T> | null>;
    /** The failure sentence, already translated, while failed. */
    message: Ref<string | null>;
    /** The 422 errors of the last start (on its fields, e.g. `text` or `photo`) or retry (`retry`). */
    errors: Ref<Record<string, string>>;
    /** Whole seconds since the estimate started, while estimating. */
    elapsed: Ref<number>;
    start(target: UrlMethodPair, data: LlmInput): Promise<void>;
    retry(): Promise<void>;
    cancel(): Promise<void>;
    reset(): void;
};

/** What an estimate is started with: strings, a File (multipart) or a list of rows (JSON). */
export type LlmInput = Record<string, string | File | Record<string, string>[]>;
type Body = LlmInput;
type Kind = 'start' | 'poll' | 'other';

const POLL_MS = 2000;
// Above the server's draft_stale_after_s (210 s), so the server's own timeout answer normally arrives first.
const BACKSTOP_MS = 240_000;
const UNAVAILABLE =
    "The AI service isn't available right now. Try again later, or enter it yourself.";
const TOO_LONG = 'The estimate took too long. Try again.';

/** The HTTP status of a refused request (useHttp throws HttpResponseError for any non-422 4xx / 5xx). */
function statusOf(error: unknown): number | null {
    if (error instanceof Error && 'response' in error) {
        const response = (error as { response?: { status?: unknown } })
            .response;

        return typeof response?.status === 'number' ? response.status : null;
    }

    return null;
}

/**
 * Runs one AI estimate: start POSTs the input (a File in `data` makes it multipart) and gets a draft back; while
 * the draft is pending it is polled every 2 s, one request at a time; ready or failed ends it. A 422 on start leaves
 * the phase idle with the errors in `errors`. After 240 s without an answer the draft is cancelled and the estimate
 * fails ("took too long"). Unmounting stops the polling and cancels a pending draft, so closing the sheet cancels
 * the estimate, unless `keepOnUnmount` takes the draft over. Requests go out one after another, never side by side.
 */
export type UseLlmDraftOptions = {
    /**
     * Called on unmount while a draft is being estimated; true when the caller took the draft over (it goes on in
     * the background), so it is not cancelled.
     */
    keepOnUnmount?: (draftId: number) => boolean;
};

export function useLlmDraft<T>(
    options: UseLlmDraftOptions = {},
): UseLlmDraftReturn<T> {
    const phase = ref<LlmPhase>('idle');
    const draft = ref(null) as Ref<LlmDraft<T> | null>;
    const message = ref<string | null>(null);
    const errors = ref<Record<string, string>>({});
    const elapsed = ref(0);

    // The body of the next request; the transform reads it once, synchronously, as the request is built.
    let body: Body = {};
    const http = useHttp<Record<string, never>>();
    http.transform(() => body);

    // Every start, retry, cancel, reset and unmount begins a new run; an answer for an older run is ignored.
    let run = 0;
    let last: { target: UrlMethodPair; data: Body } | null = null;
    let queue: Promise<unknown> = Promise.resolve();
    let inFlight: Kind | null = null;
    let pollTimer: ReturnType<typeof setTimeout> | undefined;
    let tickTimer: ReturnType<typeof setInterval> | undefined;
    let backstopTimer: ReturnType<typeof setTimeout> | undefined;

    function request<R>(
        kind: Kind,
        target: UrlMethodPair,
        data: Body = {},
        onError?: (refused: Record<string, string>) => void,
    ): Promise<R> {
        const sent = queue.then(async () => {
            inFlight = kind;
            body = data;
            const pending = http.submit(target, { onError });
            body = {};

            try {
                return (await pending) as R;
            } finally {
                inFlight = null;
            }
        });
        queue = sent.catch(() => undefined);

        return sent;
    }

    // A poll is only a read, so it may be dropped; a start is never aborted (its draft would be lost, not cancelled).
    function abortPoll() {
        if (inFlight === 'poll') {
            http.cancel();
        }
    }

    function stopTimers() {
        clearTimeout(pollTimer);
        clearInterval(tickTimer);
        clearTimeout(backstopTimer);
        pollTimer = tickTimer = backstopTimer = undefined;
    }

    function begin(): number {
        stopTimers();
        run++;
        const mine = run;
        const startedAt = Date.now();

        phase.value = 'estimating';
        message.value = null;
        errors.value = {};
        elapsed.value = 0;
        tickTimer = setInterval(() => {
            elapsed.value = Math.floor((Date.now() - startedAt) / 1000);
        }, 1000);
        backstopTimer = setTimeout(() => timeOut(mine), BACKSTOP_MS);

        return mine;
    }

    function fail(text: string) {
        stopTimers();
        phase.value = 'failed';
        message.value = text;
    }

    function discard(id: number): Promise<void> {
        return request<unknown>('other', LlmDraftController.destroy(id)).then(
            () => undefined,
            () => undefined,
        );
    }

    function track(got: LlmDraft<T>) {
        draft.value = got;

        if (got.status === 'pending') {
            const mine = run;
            pollTimer = setTimeout(() => void poll(mine), POLL_MS);

            return;
        }

        if (got.status === 'ready') {
            stopTimers();
            phase.value = 'ready';

            return;
        }

        fail(got.message ?? trans(UNAVAILABLE));
    }

    async function poll(mine: number) {
        const id = draft.value?.id;

        if (mine !== run || id === undefined) {
            return;
        }

        let got: LlmDraft<T>;

        try {
            got = await request<LlmDraft<T>>(
                'poll',
                LlmDraftController.show(id),
            );
        } catch (error) {
            if (mine !== run) {
                return;
            }

            const status = statusOf(error);

            // The draft is gone or no longer ours: give up. A network blip or a server error: ask again.
            if (status !== null && status < 500) {
                draft.value = null;
                fail(trans(UNAVAILABLE));
            } else {
                pollTimer = setTimeout(() => void poll(mine), POLL_MS);
            }

            return;
        }

        if (mine === run) {
            track(got);
        }
    }

    function timeOut(mine: number) {
        if (mine !== run) {
            return;
        }

        const id = draft.value?.id;
        run++;

        // Three minutes without an answer: a hung start or poll is dropped too.
        if (inFlight === 'poll' || inFlight === 'start') {
            http.cancel();
        }

        draft.value = null;
        fail(trans(TOO_LONG));

        if (id !== undefined) {
            void discard(id);
        }
    }

    async function start(target: UrlMethodPair, data: Body): Promise<void> {
        if (phase.value === 'estimating') {
            return;
        }

        last = { target, data };
        draft.value = null;
        const mine = begin();
        let refused: Record<string, string> = {};
        let got: LlmDraft<T> | undefined;

        try {
            got = await request<LlmDraft<T> | undefined>(
                'start',
                target,
                data,
                (errs) => {
                    refused = errs;
                },
            );
        } catch {
            if (mine === run) {
                fail(trans(UNAVAILABLE));
            }

            return;
        }

        if (mine !== run) {
            // Cancelled, reset or unmounted while the request was out: drop the draft it made.
            if (got) {
                void discard(got.id);
            }

            return;
        }

        if (!got) {
            stopTimers();
            phase.value = 'idle';
            elapsed.value = 0;
            errors.value = refused;

            return;
        }

        track(got);
    }

    async function retry(): Promise<void> {
        if (phase.value !== 'failed') {
            return;
        }

        const current = draft.value;

        // Nothing to retry on the server (the start itself failed, or the draft timed out and was cancelled).
        if (!current) {
            if (last) {
                phase.value = 'idle';
                await start(last.target, last.data);
            }

            return;
        }

        const mine = begin();
        let refused: Record<string, string> = {};
        let got: LlmDraft<T> | undefined;

        try {
            got = await request<LlmDraft<T> | undefined>(
                'other',
                LlmDraftController.retry(current.id),
                {},
                (errs) => {
                    refused = errs;
                },
            );
        } catch (error) {
            if (mine === run) {
                const status = statusOf(error);

                if (status !== null && status < 500) {
                    draft.value = null;
                }

                fail(trans(UNAVAILABLE));
            }

            return;
        }

        if (mine !== run) {
            return;
        }

        if (!got) {
            errors.value = refused;
            fail(
                refused.retry ??
                    Object.values(refused)[0] ??
                    trans(UNAVAILABLE),
            );

            return;
        }

        track(got);
    }

    function clear() {
        run++;
        abortPoll();
        stopTimers();
        phase.value = 'idle';
        draft.value = null;
        message.value = null;
        errors.value = {};
        elapsed.value = 0;
    }

    async function cancel(): Promise<void> {
        const current = draft.value;
        clear();

        // A ready draft may already be in the meal form (its draft_id); only an unfinished one is dropped.
        if (current && current.status !== 'ready') {
            await discard(current.id);
        }
    }

    function reset() {
        clear();
    }

    onBeforeUnmount(() => {
        const current = draft.value;
        const estimating = phase.value === 'estimating';

        run++;
        abortPoll();
        stopTimers();

        // A start still out is dropped when it answers (its run is over); a draft being estimated is cancelled now,
        // unless the caller keeps it going in the background.
        if (estimating && current && !options.keepOnUnmount?.(current.id)) {
            void discard(current.id);
        }
    });

    return {
        phase,
        draft,
        message,
        errors,
        elapsed,
        start,
        retry,
        cancel,
        reset,
    };
}
