<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatCm, formatDate, formatKg } from '@/lib/format';
import {
    imageUrl,
    photosForPose,
    POSE_LABELS,
    resolveComparePair,
} from '@/lib/progressPhotos';
import type { PhotoPose, ProgressPhoto } from '@/types/weight';

/**
 * Two photos of one pose side by side. Hidden photos render no <img> (a neutral box) until revealed; one button
 * reveals both. Choices that stop being valid (a deleted or retaken photo) fall back to the oldest and newest.
 */
const props = defineProps<{
    photos: ProgressPhoto[];
    hidden: boolean;
    revealed: ReadonlySet<number>;
}>();

const emit = defineEmits<{
    reveal: [id: number];
    open: [photo: ProgressPhoto];
}>();

const POSES: PhotoPose[] = ['front', 'side', 'back'];

const page = usePage();
const locale = computed(() => page.props.locale as string);

const chosenPose = ref<PhotoPose | null>(null);
const beforeId = ref<number | null>(null);
const afterId = ref<number | null>(null);

const poses = computed(() =>
    POSES.filter((pose) => props.photos.some((p) => p.pose === pose)),
);
// The chosen pose while it still has photos; else the first pose with two or more; else the first with any.
const pose = computed<PhotoPose | null>(() => {
    if (chosenPose.value && poses.value.includes(chosenPose.value)) {
        return chosenPose.value;
    }

    return (
        poses.value.find((p) => photosForPose(props.photos, p).length >= 2) ??
        poses.value[0] ??
        null
    );
});
const poseList = computed(() =>
    pose.value ? photosForPose(props.photos, pose.value) : [],
);
const pair = computed(() =>
    pose.value
        ? resolveComparePair(
              props.photos,
              pose.value,
              beforeId.value,
              afterId.value,
          )
        : null,
);

const poseWord = (p: PhotoPose) => trans(POSE_LABELS[p]).toLowerCase();
const dateText = (photo: ProgressPhoto) =>
    formatDate(photo.takenOn, locale.value);
const isShown = (photo: ProgressPhoto) =>
    !props.hidden || props.revealed.has(photo.id);
const allShown = computed(() => (pair.value ?? []).every(isShown));

function setPose(value: unknown) {
    if (typeof value === 'string') {
        chosenPose.value = value as PhotoPose;
        beforeId.value = null;
        afterId.value = null;
    }
}

function choose(side: 'before' | 'after', value: unknown) {
    if (typeof value !== 'string' || !pair.value) {
        return;
    }

    // Both sides are kept from the pair on screen, so one choice never leaves the other undefined.
    beforeId.value = side === 'before' ? Number(value) : pair.value[0].id;
    afterId.value = side === 'after' ? Number(value) : pair.value[1].id;
}

function revealBoth() {
    pair.value?.forEach((photo) => emit('reveal', photo.id));
}
</script>

<template>
    <section v-if="pose" class="min-w-0 space-y-3" aria-labelledby="compare-h">
        <h2 id="compare-h" class="text-lg font-semibold">
            {{ $t('Compare') }}
        </h2>

        <div class="grid grid-cols-1 gap-3 min-[420px]:grid-cols-3">
            <div class="grid min-w-0 gap-2">
                <Label for="compare-pose">{{ $t('Pose') }}</Label>
                <Select :model-value="pose" @update:model-value="setPose">
                    <SelectTrigger id="compare-pose" class="min-h-11 w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem v-for="p in poses" :key="p" :value="p">
                            {{ $t(POSE_LABELS[p]) }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <template v-if="pair">
                <div class="grid min-w-0 gap-2">
                    <Label for="compare-before">{{ $t('Before') }}</Label>
                    <Select
                        :model-value="String(pair[0].id)"
                        @update:model-value="choose('before', $event)"
                    >
                        <SelectTrigger
                            id="compare-before"
                            class="min-h-11 w-full"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="photo in poseList"
                                :key="photo.id"
                                :value="String(photo.id)"
                                :disabled="photo.id === pair[1].id"
                            >
                                {{ dateText(photo) }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid min-w-0 gap-2">
                    <Label for="compare-after">{{ $t('After') }}</Label>
                    <Select
                        :model-value="String(pair[1].id)"
                        @update:model-value="choose('after', $event)"
                    >
                        <SelectTrigger
                            id="compare-after"
                            class="min-h-11 w-full"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="photo in poseList"
                                :key="photo.id"
                                :value="String(photo.id)"
                                :disabled="photo.id === pair[0].id"
                            >
                                {{ dateText(photo) }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </template>
        </div>

        <p v-if="!pair" class="text-sm text-muted-foreground">
            {{
                $t('Add another :pose photo on a later day to compare.', {
                    pose: poseWord(pose),
                })
            }}
        </p>

        <template v-else>
            <div class="grid grid-cols-2 gap-3">
                <figure
                    v-for="photo in pair"
                    :key="photo.id"
                    class="min-w-0 space-y-1"
                >
                    <div
                        class="relative aspect-[3/4] overflow-hidden rounded-xl border bg-muted"
                    >
                        <button
                            v-if="isShown(photo)"
                            type="button"
                            class="absolute inset-0 block size-full outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                            :aria-label="
                                $t(':Pose photo, :date', {
                                    pose: poseWord(photo.pose),
                                    date: dateText(photo),
                                })
                            "
                            @click="emit('open', photo)"
                        >
                            <img
                                :src="
                                    imageUrl(photo.id, 'thumb', photo.version)
                                "
                                alt=""
                                :width="photo.width"
                                :height="photo.height"
                                decoding="async"
                                class="size-full object-contain"
                            />
                        </button>
                    </div>
                    <figcaption class="text-sm">
                        <span class="block font-medium">
                            {{ dateText(photo) }}
                        </span>
                        <span class="block text-muted-foreground">
                            {{
                                photo.weightKg === null
                                    ? $t('No weight within 3 days')
                                    : $t(':weight kg', {
                                          weight: formatKg(
                                              photo.weightKg,
                                              locale,
                                          ),
                                      })
                            }}
                        </span>
                        <span
                            v-if="photo.waistCm !== null"
                            class="block text-muted-foreground"
                        >
                            {{
                                $t('Waist :cm cm', {
                                    cm: formatCm(photo.waistCm, locale),
                                })
                            }}
                        </span>
                    </figcaption>
                </figure>
            </div>

            <Button
                v-if="!allShown"
                type="button"
                variant="outline"
                class="min-h-11 w-full"
                @click="revealBoth"
            >
                <Eye class="size-4" aria-hidden="true" />
                {{ $t('Tap to show both') }}
            </Button>
        </template>
    </section>
</template>
