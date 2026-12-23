<script setup lang="ts">
/**
 * Fitts's law: on phones the page's primary action sits in the thumb zone, full width just above the bottom bar.
 * A spacer pads the page end so the button never covers the last content: the gap above the bottom bar, the button
 * (3rem, h-12) and a gap above it. The bar's own height is not in it: the layout's content already pads by
 * --bottom-nav-height. Hidden from the md breakpoint up.
 * It rises in (opacity + translate) when it appears; reduced motion: it just appears.
 */
withDefaults(defineProps<{ visible?: boolean }>(), { visible: true });
</script>

<template>
    <div
        aria-hidden="true"
        class="h-[calc(0.75rem+3rem+0.75rem)] shrink-0 md:hidden"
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
