<script setup lang="ts">
defineProps<{
    message?: string;
    /** Id for the message, so the field can point at it with aria-describedby. */
    id?: string;
    /** -1 makes the message itself focusable (a form-level error with no field of its own). */
    tabindex?: number;
    /** Present (any value) marks the message as a target for focusFirstError. */
    dataErrorFocus?: string;
}>();
</script>

<template>
    <div v-show="message">
        <p
            :id="id"
            :tabindex="tabindex"
            :data-error-focus="dataErrorFocus"
            class="text-sm text-red-600 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:text-red-500"
        >
            {{ message }}
        </p>
    </div>
</template>
