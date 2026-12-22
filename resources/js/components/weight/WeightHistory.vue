<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import WeightEntryController from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import WeightEntryForm from '@/components/weight/WeightEntryForm.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useConfirm } from '@/composables/useConfirm';
import { useMediaQuery } from '@/composables/useMediaQuery';
import { pulse } from '@/composables/usePulse';
import { useRubberBand } from '@/composables/useRubberBand';
import { useViewTransition } from '@/composables/useViewTransition';
import { formatDate, formatKg } from '@/lib/format';
import type { Paginated, WeightEntry } from '@/types/weight';

defineProps<{
    entries: Paginated<WeightEntry>;
    today: string;
    /** Latest logged weight, for the edit form's steppers. */
    latestKg: number | null;
}>();

const emit = defineEmits<{ saved: [measuredOn: string] }>();

/** The view-transition-name shared by the tapped row and the edit sheet. */
const MORPH_NAME = 'weight-entry';

const page = usePage();
const locale = computed(() => page.props.locale as string);
const { confirm } = useConfirm();
const viewTransition = useViewTransition();
const list = useTemplateRef<HTMLElement>('list');

const editing = ref<WeightEntry | null>(null);
/** Which element holds MORPH_NAME right now: never both, or the browser skips the transition. */
const morph = ref<'row' | 'sheet' | null>(null);
const morphId = ref<number | null>(null);

// Mobile: a bottom sheet with a drag handle (rubber band); desktop keeps the sheet without dragging.
const mobile = useMediaQuery('(max-width: 767.98px)');
const drag = useRubberBand({ enabled: mobile, onDismiss: () => closeEdit() });

const sheetStyle = computed(() => ({
    ...drag.style.value,
    viewTransitionName: morph.value === 'sheet' ? MORPH_NAME : undefined,
}));

function rowStyle(entry: WeightEntry) {
    return morph.value === 'row' && morphId.value === entry.id
        ? { viewTransitionName: MORPH_NAME }
        : undefined;
}

function rowElement(selector: string): HTMLElement | null {
    return list.value?.querySelector<HTMLElement>(selector) ?? null;
}

/** An optimistic row (temporary negative id) that the server has not stored yet: no edit or delete until it has. */
function pending(entry: WeightEntry): boolean {
    return entry.id < 0;
}

/** Tapping a row (outside its buttons) edits it, like its pencil button. */
function onRowClick(entry: WeightEntry, event: MouseEvent) {
    if (pending(entry) || (event.target as HTMLElement).closest('button, a')) {
        return;
    }

    void openEdit(entry);
}

/** Open the edit sheet; with view transitions the row morphs into it. */
async function openEdit(entry: WeightEntry) {
    if (editing.value || pending(entry)) {
        return;
    }

    drag.reset();
    morphId.value = entry.id;

    if (!viewTransition.enabled.value) {
        morph.value = null;
        editing.value = entry;

        return;
    }

    morph.value = 'row';
    await nextTick();
    await viewTransition.run(async () => {
        morph.value = 'sheet';
        editing.value = entry;
        await nextTick();
    });
}

/** Close the edit sheet; with view transitions it morphs back into its row. */
async function closeEdit() {
    if (!editing.value) {
        return;
    }

    if (!viewTransition.enabled.value) {
        morph.value = null;
        editing.value = null;

        return;
    }

    morph.value = 'sheet';
    await nextTick();
    await viewTransition.run(async () => {
        editing.value = null;
        morph.value = 'row';
        await nextTick();
        await nextTick();
    });
    morph.value = null;
}

function onOpenChange(open: boolean) {
    if (!open) {
        void closeEdit();
    }
}

// Stage the focus: the weight field gets it as soon as the sheet opens.
function focusWeight(event: Event) {
    const input = document.getElementById('edit-weight');

    if (input) {
        event.preventDefault();
        input.focus();
    }
}

// Focus goes back to the row's pencil button (also after a tap on the row itself, which is not focusable).
function returnFocus(event: Event) {
    const button = rowElement(`[data-edit-button="${morphId.value}"]`);

    if (button) {
        event.preventDefault();
        button.focus();
    }
}

async function onSaved(measuredOn: string) {
    const id = morphId.value;
    await closeEdit();
    pulse(rowElement(`[data-entry-id="${id}"]`));
    emit('saved', measuredOn);
}

async function remove(entry: WeightEntry) {
    if (pending(entry)) {
        return;
    }

    const date = formatDate(entry.measuredOn, locale.value);

    const ok = await confirm({
        title: trans('Delete this entry?'),
        text: trans(':weight kg on :date', {
            weight: formatKg(entry.weightKg, locale.value),
            date,
        }),
        confirmText: trans('Delete'),
        cancelText: trans('Cancel'),
        danger: true,
    });

    if (ok) {
        router.delete(WeightEntryController.destroy.url(entry.id), {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <section aria-labelledby="weight-history-title" class="space-y-3">
        <h2 id="weight-history-title" class="text-lg font-semibold">
            {{ $t('History') }}
        </h2>

        <p
            v-if="entries.data.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-muted-foreground"
        >
            {{ $t('Start by logging your weight') }}
        </p>

        <ul v-else ref="list" class="divide-y rounded-2xl border bg-card">
            <li
                v-for="entry in entries.data"
                :key="entry.id"
                :data-entry-id="entry.id"
                :data-entry-date="entry.measuredOn"
                :style="rowStyle(entry)"
                :data-pending="pending(entry) ? '' : undefined"
                :aria-busy="pending(entry) ? 'true' : undefined"
                :class="[
                    'flex items-center gap-2 bg-card p-3 first:rounded-t-2xl last:rounded-b-2xl',
                    pending(entry)
                        ? 'opacity-70'
                        : 'cursor-pointer hover:bg-accent/50',
                ]"
                @click="onRowClick(entry, $event)"
            >
                <div class="min-w-0 flex-1">
                    <p class="font-medium">
                        {{ formatKg(entry.weightKg, locale) }} kg
                        <span
                            v-if="entry.bodyFatPct !== null"
                            class="text-sm font-normal text-muted-foreground"
                        >
                            · {{ formatKg(entry.bodyFatPct, locale) }}%
                        </span>
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ formatDate(entry.measuredOn, locale) }}
                    </p>
                    <p
                        v-if="entry.note"
                        class="truncate text-sm text-muted-foreground"
                    >
                        {{ entry.note }}
                    </p>
                </div>

                <Button
                    variant="ghost"
                    size="icon"
                    class="size-11"
                    :data-edit-button="entry.id"
                    :disabled="pending(entry)"
                    :aria-label="
                        $t('Edit entry for :date', {
                            date: formatDate(entry.measuredOn, locale),
                        })
                    "
                    @click="openEdit(entry)"
                >
                    <Pencil />
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-11"
                    :disabled="pending(entry)"
                    :aria-label="
                        $t('Delete entry for :date', {
                            date: formatDate(entry.measuredOn, locale),
                        })
                    "
                    @click="remove(entry)"
                >
                    <Trash2 />
                </Button>
            </li>
        </ul>

        <nav
            v-if="entries.last_page > 1"
            :aria-label="$t('Pagination')"
            class="flex items-center justify-between gap-2"
        >
            <Button
                v-if="entries.prev_page_url"
                as-child
                variant="outline"
                class="h-11"
            >
                <Link :href="entries.prev_page_url" preserve-scroll prefetch>{{
                    $t('Previous')
                }}</Link>
            </Button>
            <span v-else />

            <span class="text-sm text-muted-foreground">
                {{
                    $t('Page :current of :last', {
                        current: String(entries.current_page),
                        last: String(entries.last_page),
                    })
                }}
            </span>

            <Button
                v-if="entries.next_page_url"
                as-child
                variant="outline"
                class="h-11"
            >
                <Link :href="entries.next_page_url" preserve-scroll prefetch>{{
                    $t('Next')
                }}</Link>
            </Button>
            <span v-else />
        </nav>

        <Sheet :open="editing !== null" @update:open="onOpenChange">
            <SheetContent
                side="bottom"
                :class="[
                    'max-h-[90dvh] overflow-y-auto',
                    // Drag: a solid shadow copy below the sheet fills the gap while it is pulled up past open (it is
                    // off-screen at rest); a shadow, unlike ::after, is not clipped by the sheet's own scrolling.
                    mobile &&
                        'shadow-[0_3rem_0_0_var(--popover),0_10px_15px_-3px_rgb(0_0_0/0.1)]',
                ]"
                overlay-class="bg-black/50 backdrop-blur-[3px]"
                :style="sheetStyle"
                :data-morph="morph ? '' : undefined"
                :data-drag-state="mobile ? drag.state.value : undefined"
                @open-auto-focus="focusWeight"
                @close-auto-focus="returnFocus"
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
                    <div
                        class="h-1.5 w-12 rounded-full bg-muted-foreground/40"
                    />
                </div>
                <SheetHeader>
                    <SheetTitle>{{ $t('Edit entry') }}</SheetTitle>
                    <SheetDescription>
                        {{
                            $t(
                                'Change the weight, date, body fat or note of this entry.',
                            )
                        }}
                    </SheetDescription>
                </SheetHeader>
                <div v-if="editing" class="px-4 pb-4">
                    <WeightEntryForm
                        :key="editing.id"
                        :today="today"
                        :entry="editing"
                        :latest-kg="latestKg"
                        id-prefix="edit"
                        @saved="onSaved"
                    />
                </div>
            </SheetContent>
        </Sheet>
    </section>
</template>
