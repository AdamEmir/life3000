<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import BodyMeasurementController from '@/actions/App/Modules/Weight/Http/Controllers/BodyMeasurementController';
import MeasurementForm from '@/components/weight/MeasurementForm.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useConfirm } from '@/composables/useConfirm';
import { formatCm, formatDate } from '@/lib/format';
import { SITES, siteLabel } from '@/lib/measurements';
import type { BodyMeasurement, Paginated } from '@/types/weight';

defineProps<{
    entries: Paginated<BodyMeasurement>;
    today: string;
}>();

const page = usePage();
const locale = computed(() => page.props.locale as string);
const { confirm } = useConfirm();
const editing = ref<BodyMeasurement | null>(null);
const editButtons = ref(new Map<number, HTMLElement>());
let lastEdited: number | null = null;

/** "Waist 84.5 · Hip 98.0": the sites logged that day. */
function sitesText(entry: BodyMeasurement): string {
    return SITES.flatMap((site) => {
        const value = entry[`${site}Cm` as keyof BodyMeasurement];

        return value === null
            ? []
            : [
                  `${trans(siteLabel(site))} ${formatCm(Number(value), locale.value)}`,
              ];
    }).join(' · ');
}

function openEdit(entry: BodyMeasurement) {
    lastEdited = entry.id;
    editing.value = entry;
}

// Focus goes back to the row's pencil button when the sheet closes.
function returnFocus(event: Event) {
    const button =
        lastEdited === null ? undefined : editButtons.value.get(lastEdited);

    if (button) {
        event.preventDefault();
        button.focus();
    }
}

async function remove(entry: BodyMeasurement) {
    const ok = await confirm({
        title: trans('Delete the measurements from :date?', {
            date: formatDate(entry.measuredOn, locale.value),
        }),
        text: trans('They are removed for good.'),
        confirmText: trans('Delete'),
        cancelText: trans('Keep'),
        danger: true,
    });

    if (ok) {
        router.delete(BodyMeasurementController.destroy.url(entry.id), {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <section aria-labelledby="measurement-history-title" class="space-y-3">
        <h2 id="measurement-history-title" class="text-lg font-semibold">
            {{ $t('History') }}
        </h2>

        <p
            v-if="entries.data.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-muted-foreground"
        >
            {{
                $t(
                    "No measurements yet. Add your waist to see progress the scale can't show.",
                )
            }}
        </p>

        <ul v-else class="divide-y rounded-2xl border bg-card">
            <li
                v-for="entry in entries.data"
                :key="entry.id"
                :data-entry-id="entry.id"
                class="flex items-center gap-2 p-3"
            >
                <div class="min-w-0 flex-1">
                    <p class="font-medium">
                        {{ formatDate(entry.measuredOn, locale) }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ sitesText(entry) }}
                    </p>
                    <p
                        v-if="entry.note"
                        class="truncate text-sm text-muted-foreground"
                    >
                        {{ entry.note }}
                    </p>
                </div>

                <Button
                    :ref="
                        (el) => {
                            const node = (el as { $el?: HTMLElement } | null)
                                ?.$el;
                            if (node) editButtons.set(entry.id, node);
                        }
                    "
                    variant="ghost"
                    size="icon"
                    class="size-11 shrink-0"
                    :aria-label="
                        $t('Edit measurements for :date', {
                            date: formatDate(entry.measuredOn, locale),
                        })
                    "
                    @click="openEdit(entry)"
                >
                    <Pencil aria-hidden="true" />
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-11 shrink-0"
                    :aria-label="
                        $t('Delete measurements for :date', {
                            date: formatDate(entry.measuredOn, locale),
                        })
                    "
                    @click="remove(entry)"
                >
                    <Trash2 aria-hidden="true" />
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

        <Sheet
            :open="editing !== null"
            @update:open="(open: boolean) => !open && (editing = null)"
        >
            <SheetContent
                side="bottom"
                class="max-h-[90dvh] overflow-y-auto"
                overlay-class="bg-black/50 backdrop-blur-[3px]"
                @close-auto-focus="returnFocus"
            >
                <SheetHeader>
                    <SheetTitle>{{ $t('Edit measurements') }}</SheetTitle>
                    <SheetDescription>
                        {{
                            $t(
                                'Change the sites, date or note. A blank site is cleared.',
                            )
                        }}
                    </SheetDescription>
                </SheetHeader>
                <div v-if="editing" class="px-4 pb-4">
                    <MeasurementForm
                        :key="editing.id"
                        :today="today"
                        :entry="editing"
                        id-prefix="edit"
                        @saved="editing = null"
                    />
                </div>
            </SheetContent>
        </Sheet>
    </section>
</template>
