import { House, Settings } from '@lucide/vue';
import { dashboard } from '@/routes';
import { edit as editProfile } from '@/routes/profile';
import type { NavItem } from '@/types';

/**
 * Single source for the sidebar and the mobile bottom tabs.
 *
 * Titles are translation keys; translate them where they are rendered.
 * Later tasks and milestones append entries here.
 */
export function mainNavItems(): NavItem[] {
    return [
        { title: 'Today', href: dashboard(), icon: House },
        { title: 'Settings', href: editProfile(), icon: Settings },
    ];
}
