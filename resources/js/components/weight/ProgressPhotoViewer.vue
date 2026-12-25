<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, watch } from 'vue';
import ProgressPhotoController from '@/actions/App/Modules/Weight/Http/Controllers/ProgressPhotoController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useConfirm } from '@/composables/useConfirm';
import { formatDate } from '@/lib/format';
import { imageUrl, poseWord } from '@/lib/progressPhotos';
import type { ProgressPhoto } from '@/types/weight';

/**
 * The full-size photo in a Dialog (focus trap and Escape come from the Dialog). Closing returns focus to the element
 * that opened it. "Delete photo" asks first, naming the pose and date.
 */
const props = defineProps<{ photo: ProgressPhoto | null }>();
const emit = defineEmits<{ close: []; removing: [id: number] }>();

const page = usePage();
const locale = computed(() => page.props.locale as string);
const { confirm } = useConfirm();

let opener: HTMLElement | null = null;

// Sync, so the opener is read before the dialog moves focus into itself.
watch(
    () => props.photo,
    (photo) => {
        if (photo && document.activeElement instanceof HTMLElement) {
            opener = document.activeElement;
        }
    },
    { flush: 'sync' },
);

const info = computed(() => {
    if (!props.photo) {
        return null;
    }

    return {
        pose: poseWord(props.photo.pose),
        date: formatDate(props.photo.takenOn, locale.value),
    };
});

function returnFocus(event: Event) {
    if (opener?.isConnected) {
        event.preventDefault();
        opener.focus();
    }

    opener = null;
}

async function remove() {
    if (!props.photo || !info.value) {
        return;
    }

    const id = props.photo.id;
    const ok = await confirm({
        title: trans('Delete the :pose photo from :date?', info.value),
        text: trans('The photo is removed for good.'),
        confirmText: trans('Delete photo'),
        cancelText: trans('Keep'),
        danger: true,
    });

    if (ok) {
        // Before the request, so the page can pick the tile that takes focus while this one is still listed.
        emit('removing', id);
        router.delete(ProgressPhotoController.destroy.url(id), {
            preserveScroll: true,
        });
        emit('close');
    }
}
</script>

<template>
    <Dialog
        :open="photo !== null"
        @update:open="(open: boolean) => !open && emit('close')"
    >
        <DialogContent
            class="max-h-[95dvh] w-full max-w-[calc(100%-1rem)] overflow-y-auto p-4 sm:max-w-lg"
            @close-auto-focus="returnFocus"
        >
            <template v-if="photo && info">
                <DialogTitle class="pr-8">
                    {{ $t(':Pose photo, :date', info) }}
                </DialogTitle>
                <DialogDescription class="sr-only">
                    {{ $t('Full-size progress photo.') }}
                </DialogDescription>

                <div
                    class="mx-auto w-full overflow-hidden rounded-xl bg-muted"
                    :style="{
                        aspectRatio: `${photo.width} / ${photo.height}`,
                        maxHeight: '65dvh',
                    }"
                >
                    <img
                        :src="imageUrl(photo.id, 'full', photo.version)"
                        :alt="$t(':Pose photo, :date', info)"
                        :width="photo.width"
                        :height="photo.height"
                        decoding="async"
                        class="size-full object-contain"
                    />
                </div>

                <Button
                    type="button"
                    variant="destructive"
                    class="min-h-11"
                    @click="remove"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                    {{ $t('Delete photo') }}
                </Button>
            </template>
        </DialogContent>
    </Dialog>
</template>
