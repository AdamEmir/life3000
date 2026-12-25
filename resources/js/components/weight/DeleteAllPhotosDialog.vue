<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref, useTemplateRef } from 'vue';
import ProgressPhotoController from '@/actions/App/Modules/Weight/Http/Controllers/ProgressPhotoController';
import FormActions from '@/components/FormActions.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

/** "Delete all progress photos": a password-confirmed Dialog, the same pattern as Delete account. */
const open = ref(false);
const passwordInput = useTemplateRef('passwordInput');
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button
                variant="destructive"
                class="min-h-11"
                data-test="delete-all-photos-button"
            >
                {{ $t('Delete all progress photos') }}
            </Button>
        </DialogTrigger>
        <DialogContent>
            <Form
                v-bind="ProgressPhotoController.destroyAll.form()"
                reset-on-success
                :options="{ preserveScroll: true }"
                class="space-y-6"
                v-slot="{ errors, processing, reset, clearErrors }"
                @success="open = false"
                @error="() => passwordInput?.focus()"
            >
                <DialogHeader class="space-y-3">
                    <DialogTitle>{{
                        $t('Delete all progress photos')
                    }}</DialogTitle>
                    <DialogDescription>
                        {{
                            $t(
                                'Every progress photo is removed for good. Enter your password to confirm.',
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="delete-photos-password" class="sr-only">{{
                        $t('Password')
                    }}</Label>
                    <PasswordInput
                        id="delete-photos-password"
                        name="password"
                        ref="passwordInput"
                        autocomplete="current-password"
                        :placeholder="$t('Password')"
                        :aria-invalid="errors.password ? 'true' : undefined"
                        :aria-describedby="
                            errors.password
                                ? 'delete-photos-password-error'
                                : undefined
                        "
                    />
                    <InputError
                        id="delete-photos-password-error"
                        :message="errors.password"
                    />
                </div>

                <FormActions>
                    <DialogClose as-child>
                        <Button
                            type="button"
                            variant="secondary"
                            class="min-h-11"
                            @click="
                                () => {
                                    clearErrors();
                                    reset();
                                }
                            "
                        >
                            {{ $t('Cancel') }}
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        class="min-h-11"
                        :disabled="processing"
                        data-test="confirm-delete-all-photos-button"
                    >
                        {{ $t('Delete all photos') }}
                    </Button>
                </FormActions>
            </Form>
        </DialogContent>
    </Dialog>
</template>
