<script setup lang="ts">
import { Check, Loader2, Save } from '@lucide/vue';
import { computed } from 'vue';
import type { HTMLAttributes } from 'vue';
import CrossfadeIcon from '@/components/motion/CrossfadeIcon.vue';
import { Button } from '@/components/ui/button';
import type { ButtonVariants } from '@/components/ui/button';
import type { SaveState } from '@/composables/useSaveState';

/**
 * Submit button whose icon cross-fades idle (save) -> saving (spinner) -> saved (check) -> idle; see
 * useSaveState. The button carries `data-state` for tests; the label stays "Save" so its name never changes.
 */
const props = withDefaults(
    defineProps<{
        state: SaveState;
        disabled?: boolean;
        variant?: ButtonVariants['variant'];
        class?: HTMLAttributes['class'];
    }>(),
    { disabled: false, variant: 'default', class: undefined },
);

const icon = computed(() => {
    switch (props.state) {
        case 'saving':
            return Loader2;
        case 'saved':
            return Check;
        default:
            return Save;
    }
});
</script>

<template>
    <Button
        type="submit"
        :variant="variant"
        :class="['rounded-xl', props.class]"
        :disabled="disabled || state === 'saving'"
        :aria-busy="state === 'saving' ? 'true' : undefined"
        :data-state="state"
    >
        <CrossfadeIcon
            :icon="icon"
            :state="state"
            :icon-class="state === 'saving' ? 'size-4 animate-spin' : 'size-4'"
        />
        <slot>{{ $t('Save') }}</slot>
    </Button>
</template>
