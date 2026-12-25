<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Camera } from '@lucide/vue';
import {
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import ProgressPhotoController from '@/actions/App/Modules/Weight/Http/Controllers/ProgressPhotoController';
import { index as weightIndex } from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import BodyTabs from '@/components/weight/BodyTabs.vue';
import DeleteAllPhotosDialog from '@/components/weight/DeleteAllPhotosDialog.vue';
import PhotoCompare from '@/components/weight/PhotoCompare.vue';
import ProgressPhotoGrid from '@/components/weight/ProgressPhotoGrid.vue';
import ProgressPhotoUpload from '@/components/weight/ProgressPhotoUpload.vue';
import ProgressPhotoViewer from '@/components/weight/ProgressPhotoViewer.vue';
import { createPhotoReveal } from '@/lib/photoReveal';
import { focusAfterDelete } from '@/lib/progressPhotos';
import type { ProgressPhoto } from '@/types/weight';

const props = defineProps<{
    photos: ProgressPhoto[];
    hidePhotos: boolean;
    today: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Body', href: weightIndex() }],
    },
});

const hide = ref(props.hidePhotos);
const revealed = ref<ReadonlySet<number>>(new Set());
const viewing = ref<ProgressPhoto | null>(null);
const adding = ref(false);
const addButton = useTemplateRef<{ $el: HTMLElement }>('addButton');

const reveal = createPhotoReveal((ids) => {
    revealed.value = ids;

    // Hiding everything (idle, or the page was left) also closes the full view.
    if (ids.size === 0) {
        viewing.value = null;
    }
});

// The tile that takes focus when the photo being deleted from the viewer is gone (null: "Add photo").
let focusTileId: number | null = null;

function removing(id: number) {
    focusTileId = focusAfterDelete(props.photos, id);
}

// A photo went (deleted from the viewer, or delete all): focus moves to a tile that still exists, or to "Add photo"
// when none is left, never to the removed opener.
watch(
    () => props.photos.length,
    (count, before) => {
        if (count >= before) {
            return;
        }

        const tileId = count === 0 ? null : focusTileId;
        focusTileId = null;

        void nextTick(() => {
            const tile =
                tileId === null
                    ? null
                    : document.querySelector<HTMLElement>(
                          `[data-photo-id="${tileId}"]`,
                      );

            (tile ?? addButton.value?.$el)?.focus();
        });
    },
);

watch(
    () => props.hidePhotos,
    (value) => (hide.value = value),
);

function setHide(value: boolean | 'indeterminate') {
    const next = value === true;
    const previous = hide.value;
    hide.value = next;

    if (next) {
        reveal.hideAll();
    }

    router.patch(
        ProgressPhotoController.updatePrivacy.url(),
        { hide_progress_photos: next },
        {
            preserveScroll: true,
            onError: () => (hide.value = previous),
        },
    );
}

function onPageHidden() {
    reveal.hideAll();
    viewing.value = null;
}

function onVisibility() {
    if (document.visibilityState === 'hidden') {
        onPageHidden();
    }
}

const onActivity = () => reveal.activity();

onMounted(() => {
    document.addEventListener('visibilitychange', onVisibility);
    window.addEventListener('pagehide', onPageHidden);
    document.addEventListener('pointerdown', onActivity);
    document.addEventListener('keydown', onActivity);
});

onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', onVisibility);
    window.removeEventListener('pagehide', onPageHidden);
    document.removeEventListener('pointerdown', onActivity);
    document.removeEventListener('keydown', onActivity);
    reveal.dispose();
});
</script>

<template>
    <Head :title="$t('Progress photos')" />

    <div
        class="mx-auto flex w-full max-w-3xl min-w-0 flex-1 flex-col gap-6 p-4"
    >
        <h1 class="text-2xl font-semibold">{{ $t('Body') }}</h1>
        <BodyTabs />

        <p class="text-sm text-muted-foreground">
            {{
                $t(
                    "Only you can see these photos. They're stored privately, never sent to AI, and not included in your data export.",
                )
            }}
        </p>

        <div class="space-y-2">
            <Button ref="addButton" class="min-h-11" @click="adding = true">
                <Camera class="size-4" aria-hidden="true" />
                {{ $t('Add photo') }}
            </Button>
            <p class="text-sm text-muted-foreground">
                {{
                    $t(
                        'Same spot, same light, same clothes. Hold the phone at chest height or use the timer.',
                    )
                }}
            </p>
        </div>

        <div class="flex min-w-0 items-start gap-3">
            <Checkbox
                id="hide-photos"
                class="mt-1"
                :model-value="hide"
                aria-describedby="hide-photos-help"
                @update:model-value="setHide"
            />
            <div class="min-w-0 space-y-1">
                <Label for="hide-photos" class="min-h-6">
                    {{ $t('Hide photos until I tap') }}
                </Label>
                <p id="hide-photos-help" class="text-sm text-muted-foreground">
                    {{
                        $t(
                            "Photos stay hidden until you tap them, and hide again when you leave the app or after a minute. Your phone's app switcher may still show a photo you just looked at.",
                        )
                    }}
                </p>
            </div>
        </div>

        <p
            v-if="photos.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-muted-foreground"
        >
            {{
                $t(
                    'No progress photos yet. Take one today to compare later. Only you can see them.',
                )
            }}
        </p>

        <template v-else>
            <PhotoCompare
                :photos="photos"
                :hidden="hide"
                :revealed="revealed"
                @reveal="reveal.reveal"
                @open="viewing = $event"
            />

            <ProgressPhotoGrid
                :photos="photos"
                :hidden="hide"
                :revealed="revealed"
                @reveal="reveal.reveal"
                @open="viewing = $event"
            />

            <div>
                <DeleteAllPhotosDialog />
            </div>
        </template>

        <ProgressPhotoUpload v-model:open="adding" :today="today" />
        <ProgressPhotoViewer
            :photo="viewing"
            @close="viewing = null"
            @removing="removing"
        />
    </div>
</template>
