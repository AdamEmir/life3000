<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import ProgressPhotoController from '@/actions/App/Modules/Weight/Http/Controllers/ProgressPhotoController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { POSE_LABELS, POSES } from '@/lib/progressPhotos';
import { createStaleGuard } from '@/lib/staleGuard';
import { prepareUpload, UploadError } from '@/lib/prepareUpload';
import type { UploadReason } from '@/lib/prepareUpload';
import type { PhotoPose } from '@/types/weight';

/**
 * The "Add photo" Sheet: date, pose and a photo. The file is re-encoded in the browser (prepareUpload) as soon as it
 * is picked, so a problem shows beside the field at once. While it is read or sent, submitting is blocked, so a
 * double tap cannot send two retakes.
 */
const props = defineProps<{ today: string }>();
const open = defineModel<boolean>('open', { required: true });

const takenOn = ref(props.today);
const pose = ref<PhotoPose>('front');
const prepared = ref<File | null>(null);
const preparing = ref(false);
const sending = ref(false);
const errors = ref<Record<string, string>>({});
// A photo still being read when the sheet closes must not land in the next opening.
const reading = createStaleGuard();

const reasons: Record<UploadReason, string> = {
    unsupported: "This file type can't be used. Choose a photo.",
    unreadable: 'This photo could not be read. Try another one.',
    'too-many-pages': 'This photo could not be read. Try another one.',
    'too-large': 'This photo is too large. Try a smaller one.',
};

function reset() {
    reading.invalidate();
    preparing.value = false;
    takenOn.value = props.today;
    pose.value = 'front';
    prepared.value = null;
    errors.value = {};
}

// Closing the sheet without saving drops the picked photo and any errors, so Save never sends an earlier file.
watch(open, (isOpen) => {
    if (!isOpen) {
        reset();
    }
});

async function onFile(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0];

    prepared.value = null;
    delete errors.value.photo;

    if (!file) {
        return;
    }

    const ticket = reading.next();
    preparing.value = true;

    try {
        const result = await prepareUpload(file, { purpose: 'progress' });

        if (reading.isCurrent(ticket)) {
            prepared.value = result;
        }
    } catch (error) {
        if (reading.isCurrent(ticket)) {
            errors.value.photo =
                reasons[
                    error instanceof UploadError ? error.reason : 'unreadable'
                ];
        }
    } finally {
        if (reading.isCurrent(ticket)) {
            preparing.value = false;
        }
    }
}

function submit() {
    if (sending.value || preparing.value) {
        return;
    }

    if (!prepared.value) {
        errors.value = {
            ...errors.value,
            photo: errors.value.photo ?? 'Choose a photo.',
        };

        return;
    }

    sending.value = true;
    errors.value = {};

    router.post(
        ProgressPhotoController.store.url(),
        { taken_on: takenOn.value, pose: pose.value, photo: prepared.value },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                reset();
            },
            onError: (serverErrors) => {
                errors.value = serverErrors;
            },
            onFinish: () => {
                sending.value = false;
            },
        },
    );
}
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent
            side="bottom"
            class="max-h-[90dvh] overflow-y-auto"
            overlay-class="bg-black/50 backdrop-blur-[3px]"
        >
            <SheetHeader>
                <SheetTitle>{{ $t('Add photo') }}</SheetTitle>
                <SheetDescription>
                    {{
                        $t(
                            'A photo for the same day and pose replaces the old one.',
                        )
                    }}
                </SheetDescription>
            </SheetHeader>

            <form class="min-w-0 space-y-4 px-4 pb-4" @submit.prevent="submit">
                <div class="grid min-w-0 gap-2">
                    <Label for="photo-date">{{ $t('Date') }}</Label>
                    <Input
                        id="photo-date"
                        v-model="takenOn"
                        type="date"
                        class="h-11"
                        :max="today"
                        required
                        :aria-invalid="errors.taken_on ? 'true' : undefined"
                        :aria-describedby="
                            errors.taken_on ? 'photo-date-error' : undefined
                        "
                    />
                    <InputError
                        id="photo-date-error"
                        :message="errors.taken_on"
                    />
                </div>

                <fieldset
                    class="grid min-w-0 gap-2"
                    :aria-describedby="
                        errors.pose ? 'photo-pose-error' : undefined
                    "
                >
                    <legend class="mb-2 text-sm leading-none font-medium">
                        {{ $t('Pose') }}
                    </legend>
                    <div class="grid grid-cols-3 gap-2">
                        <label
                            v-for="option in POSES"
                            :key="option"
                            class="flex min-h-11 min-w-0 cursor-pointer items-center justify-center gap-2 rounded-lg border px-2 text-sm font-medium has-[:checked]:border-primary has-[:checked]:bg-primary/10 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring has-[:focus-visible]:ring-offset-2 has-[:focus-visible]:ring-offset-background"
                        >
                            <input
                                v-model="pose"
                                type="radio"
                                name="pose"
                                :value="option"
                                class="size-4 accent-primary outline-none"
                            />
                            {{ $t(POSE_LABELS[option]) }}
                        </label>
                    </div>
                    <InputError id="photo-pose-error" :message="errors.pose" />
                </fieldset>

                <div class="grid min-w-0 gap-2">
                    <Label for="photo-file">{{ $t('Photo') }}</Label>
                    <Input
                        id="photo-file"
                        type="file"
                        accept="image/*"
                        :disabled="preparing"
                        class="h-11 min-w-0 pt-2"
                        :aria-invalid="errors.photo ? 'true' : undefined"
                        :aria-describedby="
                            errors.photo ? 'photo-file-error' : undefined
                        "
                        @change="onFile"
                    />
                    <InputError
                        id="photo-file-error"
                        :message="errors.photo ? $t(errors.photo) : undefined"
                    />
                </div>

                <Button
                    type="submit"
                    class="min-h-11"
                    :disabled="sending || preparing"
                >
                    {{ sending ? $t('Saving…') : $t('Save') }}
                </Button>
            </form>
        </SheetContent>
    </Sheet>
</template>
