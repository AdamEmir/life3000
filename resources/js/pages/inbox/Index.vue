<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { edit } from '@/routes/notifications';
import { index } from '@/routes/inbox';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { isSitePath } from '@/lib/inbox';
import type { InboxItem } from '@/types/reminders';
import type { Paginated } from '@/types/vehicles';

/**
 * Notifications: the event reminders kept for the signed-in user, today's first. Opening the page marks them read; the
 * items of this visit still show "New".
 */
const props = defineProps<{
    items: Paginated<InboxItem>;
    hasDevices: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Notifications', href: index() }],
    },
});

const page = usePage();
const locale = computed(() => page.props.locale as string);

const today = computed(() => props.items.data.filter((item) => item.today));
const earlier = computed(() => props.items.data.filter((item) => !item.today));
const sections = computed(() => [
    { id: 'inbox-today', title: 'Today', items: today.value },
    { id: 'inbox-earlier', title: 'Earlier', items: earlier.value },
]);
</script>

<template>
    <Head :title="$t('Notifications')" />

    <div class="mx-auto w-full max-w-2xl min-w-0 space-y-6 p-4">
        <h1 class="text-xl font-semibold tracking-tight">
            {{ $t('Notifications') }}
        </h1>

        <div
            v-if="items.data.length === 0"
            class="space-y-3 rounded-xl border border-dashed p-6 text-center text-muted-foreground"
        >
            <p>
                {{
                    $t(
                        'No notifications yet. Car, road tax and insight reminders show up here, even when push is off.',
                    )
                }}
            </p>
            <Button v-if="!hasDevices" as-child variant="outline" class="h-11">
                <Link :href="edit()">{{
                    $t('Turn on push notifications')
                }}</Link>
            </Button>
        </div>

        <template v-else>
            <template v-for="section in sections" :key="section.id">
                <section
                    v-if="section.items.length > 0"
                    :aria-labelledby="section.id"
                    class="space-y-2"
                >
                    <h2 :id="section.id" class="text-base font-medium">
                        {{ $t(section.title) }}
                    </h2>
                    <ul class="divide-y rounded-2xl border bg-card">
                        <li
                            v-for="item in section.items"
                            :key="item.id"
                            class="first:rounded-t-2xl last:rounded-b-2xl"
                            :data-item-id="item.id"
                        >
                            <component
                                :is="isSitePath(item.url) ? Link : 'div'"
                                :href="
                                    isSitePath(item.url) ? item.url : undefined
                                "
                                class="flex min-h-11 items-start gap-3 rounded-[inherit] p-3 outline-none"
                                :class="
                                    isSitePath(item.url)
                                        ? 'hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset'
                                        : ''
                                "
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium break-words">
                                        {{ item.title }}
                                    </p>
                                    <p
                                        class="text-sm break-words text-muted-foreground"
                                    >
                                        {{ item.body }}
                                    </p>
                                </div>
                                <div
                                    class="flex shrink-0 flex-col items-end gap-1"
                                >
                                    <span class="text-sm text-muted-foreground">
                                        {{
                                            item.today
                                                ? item.localTime
                                                : formatDate(
                                                      item.localDate,
                                                      locale,
                                                  )
                                        }}
                                    </span>
                                    <Badge v-if="item.unread">{{
                                        $t('New')
                                    }}</Badge>
                                </div>
                            </component>
                        </li>
                    </ul>
                </section>
            </template>
        </template>

        <nav
            v-if="items.last_page > 1"
            :aria-label="$t('Pagination')"
            class="flex items-center justify-between gap-2"
        >
            <Button
                v-if="items.prev_page_url"
                as-child
                variant="outline"
                class="h-11"
            >
                <Link :href="items.prev_page_url" preserve-scroll>{{
                    $t('Newer')
                }}</Link>
            </Button>
            <span v-else />
            <span class="text-sm text-muted-foreground">
                {{
                    $t('Page :current of :last', {
                        current: String(items.current_page),
                        last: String(items.last_page),
                    })
                }}
            </span>
            <Button
                v-if="items.next_page_url"
                as-child
                variant="outline"
                class="h-11"
            >
                <Link :href="items.next_page_url" preserve-scroll>{{
                    $t('Older')
                }}</Link>
            </Button>
            <span v-else />
        </nav>
    </div>
</template>
