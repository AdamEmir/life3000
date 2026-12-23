<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { SendHorizontal } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, onMounted, ref } from 'vue';
import ChatMessageController from '@/actions/App/Modules/Insights/Http/Controllers/ChatMessageController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { focusFirstError } from '@/lib/focusFirstError';

/**
 * The question box of the chat. With a keyboard, Enter sends and Shift+Enter starts a new line; on touch screens
 * Enter starts a new line and Send sends. Sending is off while the box is empty or an answer is pending (the reason
 * is shown); Send stays focusable (aria-disabled), so its reason can be heard. A refused question (422) keeps its
 * text, shows the error under the box and takes the focus there.
 */
const props = defineProps<{
    /** An answer is being written: nothing can be sent until it is ready, failed or cancelled. */
    pending: boolean;
}>();
/** `sent`: the question was accepted, so an older error in the thread is stale. */
const emit = defineEmits<{ sent: [] }>();

const form = useForm({ content: '' });
const root = ref<HTMLFormElement | null>(null);
const textarea = ref<HTMLTextAreaElement | null>(null);

/** Whether the main pointer is coarse (a touch screen). Read in the browser only, so SSR stays safe. */
function coarsePointer(): boolean {
    return window.matchMedia('(pointer: coarse)').matches;
}

// Unknown until mounted: the server renders neither the keyboard hint's reference nor an enterkeyhint.
const touch = ref<boolean | null>(null);
onMounted(() => (touch.value = coarsePointer()));

const enterKeyHint = computed(() =>
    touch.value === null ? undefined : touch.value ? 'enter' : 'send',
);

const canSend = computed(
    () => form.content.trim() !== '' && !props.pending && !form.processing,
);

const describedBy = computed(() =>
    [
        touch.value === false ? 'chat-content-hint' : '',
        form.errors.content ? 'chat-content-error' : '',
    ]
        .filter(Boolean)
        .join(' '),
);

function submit() {
    if (!canSend.value) {
        return;
    }

    form.post(ChatMessageController.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            emit('sent');
        },
        onError: () => void focusFirstError(root.value),
    });
}

function onKeydown(event: KeyboardEvent) {
    // An IME still composing uses Enter to confirm the word; on a touch screen (no Shift) Enter is the new line.
    if (
        event.key !== 'Enter' ||
        event.shiftKey ||
        event.isComposing ||
        coarsePointer()
    ) {
        return;
    }

    event.preventDefault();
    submit();
}

function focusBox() {
    void nextTick(() => {
        const box = textarea.value;

        if (box) {
            box.focus();
            box.setSelectionRange(box.value.length, box.value.length);
        }
    });
}

/** Replace the text (a suggested question) and focus the box. */
function fill(text: string) {
    form.content = text;
    form.clearErrors('content');
    focusBox();
}

/** Put a cancelled question back, ahead of anything typed since, and focus the box. */
function restore(question: string) {
    const draft = form.content.trim();

    form.content =
        draft === '' || draft === question
            ? question
            : `${question}\n\n${draft}`;
    focusBox();
}

defineExpose({ fill, restore, focus: focusBox });
</script>

<template>
    <form ref="root" class="grid gap-2" novalidate @submit.prevent="submit">
        <Label for="chat-content">{{ $t('Your question') }}</Label>
        <textarea
            id="chat-content"
            ref="textarea"
            v-model="form.content"
            name="content"
            rows="2"
            maxlength="2000"
            :enterkeyhint="enterKeyHint"
            :placeholder="trans('Ask about your food, weight or car')"
            :aria-invalid="form.errors.content ? 'true' : undefined"
            :aria-describedby="describedBy"
            class="min-h-11 w-full resize-y rounded-lg border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm dark:bg-input/30 dark:aria-invalid:ring-destructive/40"
            @keydown="onKeydown"
        />
        <div aria-live="polite">
            <InputError
                id="chat-content-error"
                :message="form.errors.content"
            />
        </div>

        <div
            class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2"
        >
            <!-- Keyboard help, left out entirely on touch screens, where Enter starts a new line. -->
            <p
                id="chat-content-hint"
                class="text-sm text-muted-foreground pointer-coarse:hidden"
            >
                {{ $t('Enter sends, Shift+Enter starts a new line.') }}
            </p>
            <Button
                type="submit"
                class="ml-auto h-11 aria-disabled:cursor-not-allowed aria-disabled:opacity-50"
                :aria-disabled="canSend ? undefined : 'true'"
                :aria-describedby="pending ? 'chat-send-reason' : undefined"
                data-chat-send
            >
                <Spinner
                    v-if="form.processing"
                    aria-hidden="true"
                    class="motion-reduce:animate-none"
                />
                <SendHorizontal v-else aria-hidden="true" />
                {{ $t('Send') }}
            </Button>
        </div>
        <p
            v-if="pending"
            id="chat-send-reason"
            class="text-sm text-muted-foreground sm:text-right"
        >
            {{ $t('Wait for the answer to your last message.') }}
        </p>
    </form>
</template>
