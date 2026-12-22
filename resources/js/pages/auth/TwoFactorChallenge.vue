<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import { focusFirstError } from '@/lib/focusFirstError';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Recovery code',
            description:
                'Please confirm access to your account by entering one of your emergency recovery codes.',
            buttonText: 'login using an authentication code',
        };
    }

    return {
        title: 'Authentication code',
        description:
            'Enter the authentication code provided by your authenticator application.',
        buttonText: 'login using a recovery code',
    };
});

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});

const codeForm = ref<{ $el: HTMLElement } | null>(null);
const recoveryForm = ref<{ $el: HTMLElement } | null>(null);

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};
</script>

<template>
    <Head :title="$t('Two-factor authentication')" />

    <div class="space-y-6">
        <template v-if="!showRecoveryInput">
            <Form
                ref="codeForm"
                v-bind="store.form()"
                class="space-y-4"
                reset-on-error
                @error="
                    code = '';
                    focusFirstError(codeForm?.$el);
                "
                #default="{ errors, processing, clearErrors }"
            >
                <input type="hidden" name="code" :value="code" />
                <div
                    class="flex flex-col items-center justify-center space-y-3 text-center"
                >
                    <div class="flex w-full items-center justify-center">
                        <InputOTP
                            id="otp"
                            v-model="code"
                            :maxlength="6"
                            :disabled="processing"
                            autofocus
                            :aria-invalid="errors.code ? 'true' : undefined"
                            :aria-describedby="
                                errors.code ? 'otp-error' : undefined
                            "
                        >
                            <InputOTPGroup>
                                <InputOTPSlot
                                    v-for="index in 6"
                                    :key="index"
                                    :index="index - 1"
                                />
                            </InputOTPGroup>
                        </InputOTP>
                    </div>
                    <InputError id="otp-error" :message="errors.code" />
                </div>
                <Button type="submit" class="w-full" :disabled="processing">{{
                    $t('Continue')
                }}</Button>
                <div class="text-center text-sm text-muted-foreground">
                    <span>{{ $t('or you can') }} </span>
                    <button
                        type="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ $t(authConfigContent.buttonText) }}
                    </button>
                </div>
            </Form>
        </template>

        <template v-else>
            <Form
                ref="recoveryForm"
                v-bind="store.form()"
                class="space-y-4"
                reset-on-error
                @error="focusFirstError(recoveryForm?.$el)"
                #default="{ errors, processing, clearErrors }"
            >
                <Label for="recovery_code" class="sr-only">{{
                    $t('Recovery code')
                }}</Label>
                <Input
                    id="recovery_code"
                    name="recovery_code"
                    type="text"
                    :placeholder="$t('Enter recovery code')"
                    v-focus
                    required
                    :aria-invalid="errors.recovery_code ? 'true' : undefined"
                    :aria-describedby="
                        errors.recovery_code ? 'recovery_code-error' : undefined
                    "
                />
                <InputError
                    id="recovery_code-error"
                    :message="errors.recovery_code"
                />
                <Button type="submit" class="w-full" :disabled="processing">{{
                    $t('Continue')
                }}</Button>

                <div class="text-center text-sm text-muted-foreground">
                    <span>{{ $t('or you can') }} </span>
                    <button
                        type="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ $t(authConfigContent.buttonText) }}
                    </button>
                </div>
            </Form>
        </template>
    </div>
</template>
