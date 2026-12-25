<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { formatDate } from '@/lib/format';
import { groupByMonth, imageUrl, POSE_LABELS } from '@/lib/progressPhotos';
import type { PhotoPose, ProgressPhoto } from '@/types/weight';

/**
 * Progress photos grouped by month. With `hidden` on, a tile is a neutral "Tap to show" button until its id is in
 * `revealed`: no <img> exists for it, so nothing is downloaded or drawn. One button serves both states, so keyboard
 * focus stays on the tile after it is revealed.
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

const page = usePage();
const locale = computed(() => page.props.locale as string);
const groups = computed(() => groupByMonth(props.photos));

const poseWord = (pose: PhotoPose) => trans(POSE_LABELS[pose]).toLowerCase();
const dateText = (photo: ProgressPhoto) =>
    formatDate(photo.takenOn, locale.value);
const isShown = (photo: ProgressPhoto) =>
    !props.hidden || props.revealed.has(photo.id);

function monthHeading(month: string): string {
    return formatDate(`${month}-01`, locale.value, {
        month: 'long',
        year: 'numeric',
    });
}

function onTap(photo: ProgressPhoto) {
    if (isShown(photo)) {
        emit('open', photo);
    } else {
        emit('reveal', photo.id);
    }
}
</script>

<template>
    <div class="space-y-6">
        <section
            v-for="group in groups"
            :key="group.month"
            :aria-labelledby="`photos-${group.month}`"
            class="space-y-3"
        >
            <h2
                :id="`photos-${group.month}`"
                class="flex flex-wrap items-baseline gap-x-2 text-lg font-semibold"
            >
                {{ monthHeading(group.month) }}
                <span class="text-sm font-normal text-muted-foreground">
                    {{
                        $tChoice(
                            '{1} :count photo|[2,*] :count photos',
                            group.photos.length,
                            { count: String(group.photos.length) },
                        )
                    }}
                </span>
            </h2>

            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <li
                    v-for="photo in group.photos"
                    :key="photo.id"
                    class="min-w-0"
                >
                    <button
                        type="button"
                        class="relative block w-full overflow-hidden rounded-xl border bg-muted text-muted-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                        :style="{
                            aspectRatio: `${photo.width} / ${photo.height}`,
                        }"
                        :aria-label="
                            isShown(photo)
                                ? undefined
                                : $t('Tap to show :pose photo, :date', {
                                      pose: poseWord(photo.pose),
                                      date: dateText(photo),
                                  })
                        "
                        @click="onTap(photo)"
                    >
                        <img
                            v-if="isShown(photo)"
                            :src="imageUrl(photo.id, 'thumb', photo.version)"
                            :alt="
                                $t(':Pose photo, :date', {
                                    pose: poseWord(photo.pose),
                                    date: dateText(photo),
                                })
                            "
                            :width="photo.width"
                            :height="photo.height"
                            loading="lazy"
                            decoding="async"
                            class="absolute inset-0 size-full object-cover"
                        />
                        <span
                            v-else
                            class="absolute inset-0 flex flex-col items-center justify-center gap-2 p-2 text-sm font-medium"
                        >
                            <Eye class="size-6" aria-hidden="true" />
                            {{ $t('Tap to show') }}
                        </span>
                    </button>
                    <p class="mt-1 truncate text-sm text-muted-foreground">
                        {{ $t(POSE_LABELS[photo.pose]) }} ·
                        {{ dateText(photo) }}
                    </p>
                </li>
            </ul>
        </section>
    </div>
</template>
