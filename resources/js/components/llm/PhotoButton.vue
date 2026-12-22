<script setup lang="ts">
import { Camera, Loader2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { MAX_PDF_PAGES, prepareUpload, UploadError } from '@/lib/prepareUpload';
import type { UploadReason } from '@/lib/prepareUpload';

/**
 * The one button for adding a photo or a PDF. Phones offer their own chooser (camera, photos or files). The file is
 * made into a JPEG with prepareUpload and emitted; a file that can't be used emits a translated error instead. While
 * a PDF or HEIC photo is converted the button reads "Reading file…" and is busy. Other attributes (`class`,
 * `variant`, `aria-describedby`) go to the button; `id` is the button's, for focus.
 */
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        /** Translated, e.g. "Add a photo". */
        label: string;
        id: string;
        disabled?: boolean;
        /** `document` (a receipt) keeps more pixels, so small print stays legible. */
        purpose?: 'photo' | 'document';
    }>(),
    { disabled: false, purpose: 'photo' },
);
const emit = defineEmits<{ picked: [file: File]; error: [message: string] }>();

const input = ref<HTMLInputElement | null>(null);
const busy = ref(false);

function message(reason: UploadReason): string {
    switch (reason) {
        case 'unsupported':
            return trans(
                "This file type can't be used. Choose a photo or a PDF.",
            );
        case 'too-large':
            return trans('This file is too large. Try a smaller photo or PDF.');
        case 'too-many-pages':
            return trans('Only the first :count pages were read.', {
                count: String(MAX_PDF_PAGES),
            });
        default:
            return trans("This file can't be read. Try another photo or PDF.");
    }
}

function open() {
    if (!busy.value) {
        input.value?.click();
    }
}

async function onChange() {
    const file = input.value?.files?.[0];

    // Cleared at once, so picking the same file again still fires a change.
    if (input.value) {
        input.value.value = '';
    }

    if (!file || busy.value) {
        return;
    }

    busy.value = true;

    let prepared: File;

    try {
        prepared = await prepareUpload(file, {
            purpose: props.purpose,
            onNotice: (reason) => toast.info(message(reason)),
        });
    } catch (error) {
        emit(
            'error',
            message(error instanceof UploadError ? error.reason : 'unreadable'),
        );

        return;
    } finally {
        busy.value = false;
    }

    emit('picked', prepared);
}
</script>

<template>
    <!-- While busy the button stays focusable (aria-disabled, not disabled), so the focus is not lost. -->
    <Button
        :id="id"
        type="button"
        variant="outline"
        class="h-11 aria-busy:cursor-wait"
        v-bind="$attrs"
        :disabled="disabled"
        :aria-busy="busy || undefined"
        :aria-disabled="busy || undefined"
        @click="open"
    >
        <Loader2
            v-if="busy"
            class="motion-safe:animate-spin"
            aria-hidden="true"
        />
        <Camera v-else aria-hidden="true" />
        {{ busy ? $t('Reading file…') : label }}
    </Button>
    <span role="status" class="sr-only">{{
        busy ? $t('Reading file…') : ''
    }}</span>
    <input
        ref="input"
        type="file"
        accept="image/*,.heic,.heif,application/pdf,.pdf"
        class="sr-only"
        tabindex="-1"
        aria-hidden="true"
        @change="onChange"
    />
</template>
