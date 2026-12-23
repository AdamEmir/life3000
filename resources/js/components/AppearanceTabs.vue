<script setup lang="ts">
import { Monitor, Moon, Sun } from '@lucide/vue';
import CrossfadeIcon from '@/components/motion/CrossfadeIcon.vue';
import { useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();

const tabs = [
    { value: 'light', Icon: Sun, label: 'Light' },
    { value: 'dark', Icon: Moon, label: 'Dark' },
    { value: 'system', Icon: Monitor, label: 'System' },
] as const;
</script>

<template>
    <div
        class="inline-flex gap-1 rounded-xl bg-neutral-100 p-1 dark:bg-neutral-800"
    >
        <button
            v-for="{ value, Icon, label } in tabs"
            :key="value"
            type="button"
            :aria-pressed="appearance === value"
            @click="updateAppearance(value)"
            :class="[
                'flex items-center rounded-lg px-3.5 py-1.5 transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background max-md:min-h-11 pointer-coarse:min-h-11',
                appearance === value
                    ? 'bg-white shadow-xs dark:bg-neutral-700 dark:text-neutral-100'
                    : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
            ]"
        >
            <!-- The chosen theme's icon cross-fades (blur) to a bolder, tinted look. -->
            <CrossfadeIcon
                :icon="Icon"
                :state="appearance === value ? 'active' : 'idle'"
                :icon-class="
                    appearance === value
                        ? '-ml-1 h-4 w-4 fill-current/20 stroke-[2.5]'
                        : '-ml-1 h-4 w-4'
                "
            />
            <span class="ml-1.5 text-sm">{{ $t(label) }}</span>
        </button>
    </div>
</template>
