<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- Life3000 mark: the same artwork as public/favicon.svg and the PWA icons. Decorative: callers show the app name. -->
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 512 512"
        fill="none"
        aria-hidden="true"
        focusable="false"
        :class="className"
        v-bind="$attrs"
    >
        <rect width="512" height="512" rx="112" fill="#0E1B48" />
        <path
            d="M156 118V356H372"
            stroke="#FFFFFF"
            stroke-width="44"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
        <path
            d="M156 290H214L250 226L292 330L322 262H372"
            stroke="#E2CAD8"
            stroke-width="28"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    </svg>
</template>
