<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Bell } from '@lucide/vue';
import { computed } from 'vue';
import { badgeText } from '@/lib/inbox';
import { index } from '@/routes/inbox';

/**
 * The bell in the header: a 44 px link to the Notifications page. The accessible name carries the unread count and one
 * polite live region says it as a sentence; the visible badge is decoration for sighted users.
 */
const page = usePage();
const unread = computed(() => page.props.inbox?.unread ?? 0);
const label = computed(() =>
    unread.value > 0
        ? trans('Notifications, :count unread', {
              count: String(unread.value),
          })
        : trans('Notifications'),
);
</script>

<template>
    <!-- Never add `prefetch` to this link: opening the inbox marks everything read, so a prefetch would clear the badge. -->
    <div class="relative inline-flex">
        <Link
            :href="index()"
            class="relative inline-flex size-11 shrink-0 items-center justify-center rounded-lg text-foreground outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
            :aria-label="label"
            data-test="inbox-bell"
        >
            <Bell class="size-5" aria-hidden="true" />
            <span
                v-if="unread > 0"
                aria-hidden="true"
                class="absolute top-1 right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] leading-none font-semibold text-primary-foreground"
                data-test="inbox-badge"
            >
                {{ badgeText(unread) }}
            </span>
        </Link>
        <span class="sr-only" role="status" aria-atomic="true">
            {{
                unread > 0
                    ? $tChoice(
                          ':count unread notification|:count unread notifications',
                          unread,
                          { count: String(unread) },
                      )
                    : ''
            }}
        </span>
    </div>
</template>
