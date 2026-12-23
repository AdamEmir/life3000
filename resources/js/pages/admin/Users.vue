<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans as t } from 'laravel-vue-i18n';
import { onBeforeUnmount, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useConfirm } from '@/composables/useConfirm';
import { disable, enable, index } from '@/routes/admin/users';

type AdminUser = {
    id: number;
    name: string;
    email: string;
    joinedAt: string;
    lastSeenAt: string | null;
    verified: boolean;
    twoFactor: boolean;
    isAdmin: boolean;
    disabled: boolean;
    meals: number;
    aiCalls30d: number;
};

type PageLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    users: {
        data: AdminUser[];
        links: PageLink[];
        total: number;
    };
    search: string;
}>();

const page = usePage();
const { confirm } = useConfirm();

const query = ref(props.search);
let timer: ReturnType<typeof setTimeout> | undefined;

watch(query, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        router.get(
            index.url(),
            { search: value || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }, 300);
});

onBeforeUnmount(() => clearTimeout(timer));

function day(iso: string): string {
    return new Date(iso).toLocaleDateString();
}

function when(iso: string | null): string {
    return iso === null ? '-' : new Date(iso).toLocaleString();
}

function yes(flag: boolean): string {
    return flag ? t('Yes') : t('No');
}

function canDisable(user: AdminUser): boolean {
    return !user.isAdmin && user.id !== page.props.auth.user?.id;
}

async function toggle(user: AdminUser) {
    const turningOff = !user.disabled;

    const ok = await confirm({
        title: turningOff
            ? t('Disable :name?', { name: user.name })
            : t('Enable :name?', { name: user.name }),
        text: turningOff
            ? t("They are logged out and can't log in until enabled.")
            : t('They can log in again.'),
        confirmText: turningOff ? t('Disable') : t('Enable'),
        cancelText: t('Cancel'),
        danger: turningOff,
    });

    if (ok) {
        router.post(
            (turningOff ? disable : enable).url({ user: user.id }),
            {},
            { preserveScroll: true },
        );
    }
}

function linkLabel(label: string): string {
    if (label.includes('Previous')) {
        return t('Previous');
    }

    if (label.includes('Next')) {
        return t('Next');
    }

    return label;
}
</script>

<template>
    <Head :title="$t('Users')" />

    <h1 class="sr-only">{{ $t('Users') }}</h1>

    <div class="space-y-6">
        <div class="max-w-sm space-y-2">
            <Label for="user-search">{{ $t('Search name or email') }}</Label>
            <Input
                id="user-search"
                v-model="query"
                type="search"
                class="h-11"
                autocomplete="off"
            />
        </div>

        <p class="text-sm" role="status">
            {{
                $tChoice(':count user|:count users', users.total, {
                    count: String(users.total),
                })
            }}
        </p>

        <p
            v-if="users.data.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-muted-foreground"
        >
            {{ $t('No users found') }}
        </p>

        <Table v-else>
            <TableCaption class="sr-only">{{ $t('Users') }}</TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead scope="col">{{ $t('Name') }}</TableHead>
                    <TableHead scope="col">{{ $t('Email') }}</TableHead>
                    <TableHead scope="col">{{ $t('Joined') }}</TableHead>
                    <TableHead scope="col">{{ $t('Last seen') }}</TableHead>
                    <TableHead scope="col">{{ $t('Verified') }}</TableHead>
                    <TableHead scope="col">{{ $t('2FA') }}</TableHead>
                    <TableHead scope="col" class="text-right">
                        {{ $t('Meals') }}
                    </TableHead>
                    <TableHead scope="col" class="text-right">
                        {{ $t('AI calls (30 days)') }}
                    </TableHead>
                    <TableHead scope="col">{{ $t('Status') }}</TableHead>
                    <TableHead scope="col">{{ $t('Actions') }}</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="user in users.data" :key="user.id">
                    <TableHead scope="row">
                        {{ user.name }}
                        <Badge v-if="user.isAdmin" variant="secondary">
                            {{ $t('Admin') }}
                        </Badge>
                    </TableHead>
                    <TableCell>{{ user.email }}</TableCell>
                    <TableCell>
                        <time :datetime="user.joinedAt">{{
                            day(user.joinedAt)
                        }}</time>
                    </TableCell>
                    <TableCell>
                        <time
                            v-if="user.lastSeenAt"
                            :datetime="user.lastSeenAt"
                            >{{ when(user.lastSeenAt) }}</time
                        >
                        <span v-else>-</span>
                    </TableCell>
                    <TableCell>{{ yes(user.verified) }}</TableCell>
                    <TableCell>{{ yes(user.twoFactor) }}</TableCell>
                    <TableCell class="text-right">{{ user.meals }}</TableCell>
                    <TableCell class="text-right">
                        {{ user.aiCalls30d }}
                    </TableCell>
                    <TableCell>
                        <Badge
                            :variant="user.disabled ? 'outline' : 'secondary'"
                            :class="
                                user.disabled ? 'text-destructive-text' : ''
                            "
                        >
                            {{ user.disabled ? $t('Disabled') : $t('Active') }}
                        </Badge>
                    </TableCell>
                    <TableCell>
                        <Button
                            v-if="user.disabled"
                            variant="outline"
                            class="min-h-11"
                            :aria-label="
                                $t('Enable :name', { name: user.name })
                            "
                            @click="toggle(user)"
                        >
                            {{ $t('Enable') }}
                        </Button>
                        <Button
                            v-else-if="canDisable(user)"
                            variant="destructive"
                            class="min-h-11"
                            :aria-label="
                                $t('Disable :name', { name: user.name })
                            "
                            @click="toggle(user)"
                        >
                            {{ $t('Disable') }}
                        </Button>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>

        <nav
            v-if="users.links.length > 3"
            :aria-label="$t('Pagination')"
            class="flex flex-wrap gap-2"
        >
            <template v-for="(link, i) in users.links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    preserve-state
                    :aria-current="link.active ? 'page' : undefined"
                    :class="[
                        'inline-flex h-11 min-w-11 items-center justify-center rounded-md border px-4 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background',
                        link.active
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-muted',
                    ]"
                >
                    {{ linkLabel(link.label) }}
                </Link>
            </template>
        </nav>
    </div>
</template>
