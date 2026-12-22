<script setup lang="ts">
import { computed } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useMediaQuery } from '@/composables/useMediaQuery';
import { useRubberBand } from '@/composables/useRubberBand';

/**
 * The car pages' bottom sheet: on phones it has a drag handle and rubber-bands (dragged down far enough, it closes),
 * as the weight edit sheet does. `focus` names an element id that gets the focus when it opens; `returnFocus` names one
 * that gets it when the sheet closes, instead of the control that opened it (which may be gone by then).
 */
const props = defineProps<{
    title: string;
    description: string;
    focus?: string;
    returnFocus?: string;
}>();

const open = defineModel<boolean>('open', { required: true });

const mobile = useMediaQuery('(max-width: 767.98px)');
const drag = useRubberBand({
    enabled: mobile,
    onDismiss: () => {
        open.value = false;
    },
});

const sheetStyle = computed(() => drag.style.value);

function onOpenAutoFocus(event: Event) {
    drag.reset();
    const target = props.focus ? document.getElementById(props.focus) : null;

    if (target) {
        event.preventDefault();
        target.focus();
    }
}

function onCloseAutoFocus(event: Event) {
    const target = props.returnFocus
        ? document.getElementById(props.returnFocus)
        : null;

    if (target) {
        event.preventDefault();
        target.focus();
    }
}
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent
            side="bottom"
            :class="[
                'max-h-[90dvh] overflow-y-auto',
                mobile &&
                    'shadow-[0_3rem_0_0_var(--background),0_10px_15px_-3px_rgb(0_0_0/0.1)]',
            ]"
            overlay-class="bg-black/50 backdrop-blur-[3px]"
            :style="sheetStyle"
            :data-drag-state="mobile ? drag.state.value : undefined"
            @open-auto-focus="onOpenAutoFocus"
            @close-auto-focus="onCloseAutoFocus"
        >
            <div
                v-if="mobile"
                class="-mb-4 flex h-11 shrink-0 cursor-grab touch-none items-center justify-center select-none active:cursor-grabbing"
                aria-hidden="true"
                data-drag-handle
                @pointerdown="drag.handlers.onPointerdown"
                @pointermove="drag.handlers.onPointermove"
                @pointerup="drag.handlers.onPointerup"
                @pointercancel="drag.handlers.onPointercancel"
            >
                <div class="h-1.5 w-12 rounded-full bg-muted-foreground/40" />
            </div>
            <SheetHeader>
                <SheetTitle>{{ title }}</SheetTitle>
                <SheetDescription>{{ description }}</SheetDescription>
            </SheetHeader>
            <div class="px-4 pb-4">
                <slot />
            </div>
        </SheetContent>
    </Sheet>
</template>
