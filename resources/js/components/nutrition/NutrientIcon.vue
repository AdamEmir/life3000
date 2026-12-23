<script setup lang="ts">
import {
    Candy,
    Cuboid,
    Diamond,
    Droplet,
    Drumstick,
    Flame,
    Leaf,
    Wheat,
} from '@lucide/vue';
import type { Component } from 'vue';

export type Nutrient =
    | 'kcal'
    | 'protein'
    | 'carbs'
    | 'fat'
    | 'sugar'
    | 'addedSugar'
    | 'fibre'
    | 'sodium';

/**
 * The icon of a nutrient, beside its name wherever it is shown: a flame for kcal, a drumstick, wheat and a drop for
 * protein, carbs and fat (in their macro colours), and a sweet, a sugar cube, a leaf and a salt crystal for sugar,
 * added sugar, fibre and sodium. It is decorative (aria-hidden): the name next to it says what it is, so neither the
 * shape nor the colour is the only cue. A `class` passed in (a size) is added to its own.
 */
defineProps<{ nutrient: Nutrient }>();

const ICONS: Record<Nutrient, { icon: Component; color: string }> = {
    kcal: { icon: Flame, color: 'text-foreground' },
    protein: { icon: Drumstick, color: 'text-macro-protein' },
    carbs: { icon: Wheat, color: 'text-macro-carbs' },
    fat: { icon: Droplet, color: 'text-macro-fat' },
    sugar: { icon: Candy, color: 'text-muted-foreground' },
    addedSugar: { icon: Cuboid, color: 'text-muted-foreground' },
    fibre: { icon: Leaf, color: 'text-muted-foreground' },
    sodium: { icon: Diamond, color: 'text-muted-foreground' },
};
</script>

<template>
    <component
        :is="ICONS[nutrient].icon"
        aria-hidden="true"
        :class="['size-3.5 shrink-0', ICONS[nutrient].color]"
        :data-nutrient-icon="nutrient"
    />
</template>
