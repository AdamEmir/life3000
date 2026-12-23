<script setup lang="ts">
/**
 * Fitts's law: on phones the page's primary action sits in the thumb zone, full width just above the bottom bar.
 * A spacer pads the page end so the button never covers the last content. Hidden from the md breakpoint up.
 * It rises in (opacity + translate) when it appears; reduced motion: it just appears.
 */
withDefaults(defineProps<{ visible?: boolean }>(), { visible: true });
</script>

<template>
    <div
        aria-hidden="true"
        class="h-[calc(var(--bottom-nav-height,3.5rem)+0.75rem+3rem+0.75rem)] shrink-0 md:hidden"
    />
    <Transition name="motion-rise" appear>
        <div
            v-if="visible"
            class="fixed inset-x-0 bottom-[calc(var(--bottom-nav-height,3.5rem)+0.75rem)] z-30 px-4 md:hidden"
            data-thumb-action
        >
            <slot />
        </div>
    </Transition>
</template>
