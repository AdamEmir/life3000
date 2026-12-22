import { Car, House, Scale, Settings, Utensils } from '@lucide/vue';
import { index as foodIndex } from '@/actions/App/Modules/Nutrition/Http/Controllers/FoodDayController';
import { index as vehiclesIndex } from '@/actions/App/Modules/Vehicles/Http/Controllers/VehicleController';
import { index as weightIndex } from '@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController';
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
        { title: 'Food', href: foodIndex(), icon: Utensils },
        { title: 'Weight', href: weightIndex(), icon: Scale },
        { title: 'Car', href: vehiclesIndex(), icon: Car },
        { title: 'Settings', href: editProfile(), icon: Settings },
    ];
}
