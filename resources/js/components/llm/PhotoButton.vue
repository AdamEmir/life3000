<script setup lang="ts">
import { Camera } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { resizeImage } from '@/lib/resizeImage';

/**
 * A button that takes or picks a photo (the camera first on phones), resizes it for upload with resizeImage and
 * emits it. A photo the browser cannot decode emits a translated error instead. Other attributes (`disabled`,
 * `class`, `variant`) go to the button; `id` is the button's, for focus.
 */
defineOptions({ inheritAttrs: false });

defineProps<{
    /** Translated, e.g. "Take a photo". */
    label: string;
    id: string;
}>();
const emit = defineEmits<{ picked: [file: File]; error: [message: string] }>();

const input = ref<HTMLInputElement | null>(null);

async function onChange() {
    const file = input.value?.files?.[0];

    // Cleared at once, so picking the same photo again still fires a change.
    if (input.value) {
        input.value.value = '';
    }

    if (!file) {
        return;
    }

    let resized: File;

    try {
        resized = await resizeImage(file);
    } catch {
        emit(
            'error',
            trans("This photo can't be read. Try a JPEG or PNG photo."),
        );

        return;
    }

    emit('picked', resized);
}
</script>

<template>
    <Button
        :id="id"
        type="button"
        variant="outline"
        class="h-11"
        v-bind="$attrs"
        @click="input?.click()"
    >
        <Camera aria-hidden="true" />
        {{ label }}
    </Button>
    <input
        ref="input"
        type="file"
        accept="image/*"
        capture="environment"
        class="sr-only"
        tabindex="-1"
        aria-hidden="true"
        @change="onChange"
    />
</template>
