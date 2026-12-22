<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { forgetPushOnThisDevice } from '@/lib/push';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Email verification',
        description:
            'Please verify your email address by clicking on the link we just emailed to you.',
    },
});

defineProps<{
    status?: string;
}>();

// Shared phone: the next person must not get this account's reminders. Not awaited; logout goes ahead.
const handleLogout = () => {
    void forgetPushOnThisDevice();
};
</script>

<template>
    <Head :title="$t('Email verification')" />

    <div
        v-if="status === 'verification-link-sent'"
        class="mb-4 text-center text-sm font-medium text-success-text"
    >
        {{
            $t(
                'A new verification link has been sent to the email address you provided during registration.',
            )
        }}
    </div>

    <Form
        v-bind="send.form()"
        class="space-y-6 text-center"
        v-slot="{ processing }"
    >
        <Button :disabled="processing" variant="secondary">
            <Spinner v-if="processing" />
            {{ $t('Resend verification email') }}
        </Button>

        <TextLink
            :href="logout()"
            as="button"
            class="mx-auto block text-sm"
            @click="handleLogout"
        >
            {{ $t('Log out') }}
        </TextLink>
    </Form>
</template>
