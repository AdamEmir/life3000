<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { RotateCcw, Trash2, X } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import ChatMessageController from '@/actions/App/Modules/Insights/Http/Controllers/ChatMessageController';
import InputError from '@/components/InputError.vue';
import ChatComposer from '@/components/insights/ChatComposer.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useConfirm } from '@/composables/useConfirm';
import { useReducedMotion } from '@/composables/useReducedMotion';
import { chatBlocks } from '@/lib/chatText';
import { focusFirstError } from '@/lib/focusFirstError';
import type { ChatMessage } from '@/types/insights';

/**
 * The chat over the user's own logs: the thread (oldest first, newest at the bottom, a polite live log), the question
 * box, and Clear chat. A pending answer can be cancelled, which puts its question back in the box; a failed one can
 * be tried again. The thread follows new messages only while it is scrolled to the bottom, and always after a send.
 * Answers are the model's text, shown as text only.
 */
const props = defineProps<{ messages: ChatMessage[] }>();

const SUGGESTIONS = [
    'How was my protein last week?',
    'Am I on track for my goal weight?',
    "What's due on my car?",
];

/** Within this many pixels of the end counts as at the bottom. */
const NEAR_BOTTOM_PX = 48;

// Kept here, not read from the page's errors, so the next poll does not wipe it; cleared by the next success.
const answerError = ref<string | undefined>();

const { confirm } = useConfirm();
const reducedMotion = useReducedMotion();

const thread = ref<HTMLElement | null>(null);
const heading = ref<HTMLElement | null>(null);
const composer = ref<InstanceType<typeof ChatComposer> | null>(null);

const pendingAnswer = computed(
    () =>
        props.messages.find(
            (message) =>
                message.role === 'assistant' && message.status === 'pending',
        ) ?? null,
);

// The answer whose last retry was refused shows the error; at most one does.
const retriedId = ref<number | null>(null);
const working = ref(false);

/** Try again points at why it does nothing now (another answer is pending) and at its refused retry's error. */
function retryDescribedBy(answer: ChatMessage): string | undefined {
    const ids = [
        pendingAnswer.value !== null ? `answer-wait-${answer.id}` : '',
        retriedId.value === answer.id && answerError.value
            ? 'answer-error'
            : '',
    ].filter(Boolean);

    return ids.length ? ids.join(' ') : undefined;
}

/** The question an answer replies to: the newest user message before it. */
function questionOf(answer: ChatMessage): string | null {
    const index = props.messages.findIndex(
        (message) => message.id === answer.id,
    );

    for (let i = index - 1; i >= 0; i--) {
        if (props.messages[i].role === 'user') {
            return props.messages[i].content;
        }
    }

    return null;
}

function cancel(answer: ChatMessage) {
    // Read before the delete: the question leaves the thread with its answer.
    const question = questionOf(answer);

    router.delete(ChatMessageController.destroy(answer.id), {
        preserveScroll: true,
        onStart: () => (working.value = true),
        onFinish: () => (working.value = false),
        onSuccess: () => {
            answerError.value = undefined;

            if (question) {
                composer.value?.restore(question);
            } else {
                composer.value?.focus();
            }
        },
        // The answer arrived (or failed) just before: show it instead of an error page. Cancel goes away with the
        // reload, so the focus moves to the question box.
        onHttpException: (response) => {
            if (response.status === 404) {
                router.reload({ only: ['chat'] });
                composer.value?.focus();

                return false;
            }
        },
    });
}

function retry(answer: ChatMessage) {
    // Focusable while another answer is pending (aria-disabled), so its reason can be heard; nothing is sent.
    if (pendingAnswer.value !== null || working.value) {
        return;
    }

    retriedId.value = answer.id;

    router.post(
        ChatMessageController.retry(answer.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (working.value = true),
            onFinish: () => (working.value = false),
            // Try again is gone once the answer is pending: the focus moves to its Cancel, else (answered
            // meanwhile) to the chat heading.
            onSuccess: () => {
                answerError.value = undefined;
                void nextTick(() =>
                    (
                        thread.value?.querySelector<HTMLElement>(
                            '[data-chat-cancel]',
                        ) ?? heading.value
                    )?.focus(),
                );
            },
            onError: (errors) => {
                answerError.value = errors.answer;
                void focusFirstError(thread.value);
            },
        },
    );
}

async function clearChat() {
    const ok = await confirm({
        title: trans('Clear the chat?'),
        text: trans('Every message in this chat will be deleted.'),
        confirmText: trans('Clear chat'),
        cancelText: trans('Cancel'),
        danger: true,
    });

    if (ok) {
        router.delete(ChatMessageController.clear(), {
            preserveScroll: true,
            // Clear chat is gone with the messages: the focus moves to the heading.
            onSuccess: () => {
                answerError.value = undefined;
                void nextTick(() => heading.value?.focus());
            },
        });
    }
}

function isAtBottom(el: HTMLElement): boolean {
    return el.scrollHeight - el.scrollTop - el.clientHeight <= NEAR_BOTTOM_PX;
}

function scrollToEnd(smooth: boolean) {
    thread.value?.scrollTo({
        top: thread.value.scrollHeight,
        behavior: smooth && !reducedMotion.value ? 'smooth' : 'auto',
    });
}

onMounted(() => scrollToEnd(false));

// Runs before the DOM changes, so "at the bottom" is measured on the thread as it was.
watch(
    () => props.messages,
    (now, before) => {
        const el = thread.value;

        if (!el) {
            return;
        }

        const newestBefore = before.at(-1)?.id ?? 0;
        const justSent = now.some(
            (message) => message.role === 'user' && message.id > newestBefore,
        );

        if (justSent || isAtBottom(el)) {
            void nextTick(() => scrollToEnd(true));
        }
    },
);
</script>

<template>
    <section
        aria-labelledby="chat-title"
        class="grid gap-4 rounded-2xl border bg-card p-4 text-card-foreground shadow-sm sm:p-6"
    >
        <h2
            id="chat-title"
            ref="heading"
            tabindex="-1"
            class="rounded-lg leading-none font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
        >
            {{ $t('Ask about your logs') }}
        </h2>

        <!-- The live log is always rendered, so the first message is announced too. It wraps the list (a role on
             the <ol> itself would take away its list semantics), scrolls on its own once long and is focusable for
             keyboard scrolling. -->
        <div
            ref="thread"
            role="log"
            aria-live="polite"
            :aria-label="$t('Chat')"
            :tabindex="messages.length ? 0 : undefined"
            class="max-h-[min(32rem,60vh)] overflow-y-auto overscroll-contain rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
            data-chat-thread
        >
            <ol class="grid gap-3" :class="messages.length ? 'p-1' : undefined">
                <li
                    v-for="message in messages"
                    :key="message.id"
                    class="flex"
                    :class="
                        message.role === 'user'
                            ? 'justify-end'
                            : 'justify-start'
                    "
                    :data-chat-message="message.status"
                >
                    <div
                        v-if="message.role === 'user'"
                        class="max-w-[85%] rounded-2xl bg-primary px-3 py-2 text-primary-foreground"
                    >
                        <span class="sr-only">{{ $t('You') }}: </span>
                        <span class="break-words whitespace-pre-line">{{
                            message.content
                        }}</span>
                    </div>

                    <div
                        v-else
                        class="grid max-w-[85%] gap-2 rounded-2xl bg-muted px-3 py-2 text-foreground"
                    >
                        <span class="sr-only">{{ $t('Answer') }}: </span>

                        <template
                            v-if="message.status === 'ready' && message.content"
                        >
                            <template
                                v-for="(block, index) in chatBlocks(
                                    message.content,
                                )"
                                :key="index"
                            >
                                <p
                                    v-if="block.kind === 'p'"
                                    class="break-words whitespace-pre-line"
                                >
                                    {{ block.text }}
                                </p>
                                <ul v-else class="list-disc space-y-1 pl-5">
                                    <li
                                        v-for="(item, i) in block.items"
                                        :key="i"
                                        class="break-words"
                                    >
                                        {{ item }}
                                    </li>
                                </ul>
                            </template>
                        </template>

                        <div
                            v-else-if="message.status === 'pending'"
                            class="flex flex-wrap items-center gap-x-3 gap-y-1"
                        >
                            <span class="flex items-center gap-2">
                                <Spinner
                                    aria-hidden="true"
                                    class="motion-reduce:animate-none"
                                />
                                {{ $t('Thinking…') }}
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                class="h-11"
                                :disabled="working"
                                data-chat-cancel
                                @click="cancel(message)"
                            >
                                <X aria-hidden="true" />
                                {{ $t('Cancel') }}
                            </Button>
                        </div>

                        <div v-else class="grid gap-2">
                            <p>{{ $t("Couldn't answer this time.") }}</p>
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="h-11 aria-disabled:cursor-not-allowed aria-disabled:opacity-50"
                                    :aria-disabled="
                                        working || pendingAnswer !== null
                                            ? 'true'
                                            : undefined
                                    "
                                    :aria-describedby="
                                        retryDescribedBy(message)
                                    "
                                    @click="retry(message)"
                                >
                                    <RotateCcw aria-hidden="true" />
                                    {{ $t('Try again') }}
                                </Button>
                            </div>
                            <p
                                v-if="pendingAnswer !== null"
                                :id="`answer-wait-${message.id}`"
                                class="text-sm text-muted-foreground"
                            >
                                {{
                                    $t(
                                        'Wait for the answer to your last message.',
                                    )
                                }}
                            </p>
                            <InputError
                                v-if="retriedId === message.id"
                                id="answer-error"
                                :message="answerError"
                                :tabindex="-1"
                                data-error-focus=""
                            />
                        </div>
                    </div>
                </li>
            </ol>
        </div>

        <div v-if="!messages.length" class="flex flex-wrap gap-2">
            <Button
                v-for="suggestion in SUGGESTIONS"
                :key="suggestion"
                type="button"
                variant="outline"
                class="h-auto min-h-11 rounded-full py-2 whitespace-normal"
                @click="composer?.fill(trans(suggestion))"
            >
                {{ $t(suggestion) }}
            </Button>
        </div>

        <ChatComposer
            ref="composer"
            :pending="pendingAnswer !== null"
            @sent="answerError = undefined"
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted-foreground">
                {{ $t('Estimates from your logs, not medical advice.') }}
            </p>
            <Button
                v-if="messages.length"
                type="button"
                variant="outline"
                class="h-11"
                @click="clearChat"
            >
                <Trash2 aria-hidden="true" />
                {{ $t('Clear chat') }}
            </Button>
        </div>
    </section>
</template>
