<script setup lang="ts">
defineProps<{
    message?: string;
    /** Id for the message, so the field can point at it with aria-describedby. */
    id?: string;
}>();
</script>

<template>
    <div v-show="message">
        <p :id="id" class="text-sm text-red-600 dark:text-red-500">
            {{ message }}
        </p>
    </div>
</template>
