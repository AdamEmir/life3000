import { Car, House, Scale, Settings, Sparkles, Utensils } from '@lucide/vue';
import InsightController from '@/actions/App/Modules/Insights/Http/Controllers/InsightController';
import { index as foodIndex } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodDayController';
import { index as vehiclesIndex } from '@/actions/App/Modules/Vehicles/Http/Controllers/VehicleController';
import { index as weightIndex } from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
import { dashboard } from '@/routes';
import { edit as editProfile } from '@/routes/profile';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

/**
 * Single source for the mobile bottom tabs (exactly five) and the start of the sidebar.
 *
 * Titles are translation keys; translate them where they are rendered.
 * Later tasks and milestones append entries here.
 */
export function mainNavItems(): NavItem[] {
    return [
        { title: 'Today', href: dashboard(), icon: House },
        { title: 'Food', href: foodIndex(), icon: Utensils },
        { title: 'Body', href: weightIndex(), icon: Scale },
        { title: 'Car', href: vehiclesIndex(), icon: Car },
        { title: 'Settings', href: editProfile(), icon: Settings },
    ];
}

/**
 * The sidebar: the main items with Insights before Settings. The bottom tabs keep the five main items; on phones
 * Insights is reached from its card on Today.
 */
export function sidebarNavItems(): NavItem[] {
    const items = mainNavItems();
    const settings = items.findIndex((item) => item.title === 'Settings');

    items.splice(settings, 0, {
        title: 'Insights',
        href: InsightController.index(),
        icon: Sparkles,
    });

    return items;
}

/**
 * Whether the page at `currentPath` belongs to the nav item's section: the first path segment of the item's href
 * matches whole segments ("/weight" covers "/weight/photos", not "/weightless"). Query strings are ignored. One
 * helper for the bottom bar, the sidebar and the header, so they cannot drift.
 */
export function isSectionActive(
    currentPath: string,
    href: NavItem['href'],
): boolean {
    const pathOf = (url: string) => new URL(url, 'http://localhost').pathname;
    const section = '/' + pathOf(toUrl(href)).split('/').filter(Boolean)[0];
    const current = pathOf(currentPath);

    return current === section || current.startsWith(section + '/');
}
