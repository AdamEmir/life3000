import { trans } from 'laravel-vue-i18n';
import { formatDate, formatKm } from '@/lib/format';
import type { UpcomingService } from '@/types/vehicles';

/**
 * One line saying when a service is due, in the user's language:
 * "500 km over" / "12 days late" when overdue, "in 500 km · about 1 Jan 2027" when the km limit comes first,
 * "by 10 Jan 2027" when the date comes first, and "No record yet" without history.
 */
export function dueText(service: UpcomingService, locale: string): string {
    const date = (ymd: string) => formatDate(ymd, locale);

    if (service.status === 'unknown') {
        return trans('No record yet');
    }

    if (service.status === 'overdue') {
        const parts: string[] = [];

        if (service.remainingKm !== null && service.remainingKm < 0) {
            parts.push(
                trans(':km over', {
                    km: formatKm(-service.remainingKm, locale),
                }),
            );
        }

        if (service.daysLeft !== null && service.daysLeft < 0) {
            parts.push(
                trans(':days days late', { days: String(-service.daysLeft) }),
            );
        }

        return parts.join(' · ');
    }

    if (service.dueBy === 'km' && service.remainingKm !== null) {
        const inKm = trans('in :km', {
            km: formatKm(service.remainingKm, locale),
        });

        return service.estimatedOn
            ? `${inKm} · ${trans('about :date', { date: date(service.estimatedOn) })}`
            : inKm;
    }

    if (service.dueOn) {
        const by = trans('by :date', { date: date(service.dueOn) });

        return service.remainingKm !== null
            ? `${by} · ${trans(':km left', { km: formatKm(service.remainingKm, locale) })}`
            : by;
    }

    return '';
}

/** Translation key of each status label. */
export const statusLabels = {
    overdue: 'Overdue',
    due_soon: 'Due soon',
    ok: 'OK',
    unknown: 'No record yet',
} as const;

/** How often a service is due: "Every 10,000 km or 6 months", "Every 24 months" or "Every 10,000 km". */
export function intervalText(service: UpcomingService, locale: string): string {
    const km =
        service.intervalKm !== null
            ? formatKm(service.intervalKm, locale)
            : null;
    const months =
        service.intervalMonths !== null ? String(service.intervalMonths) : null;

    if (km && months) {
        return trans('Every :km or :months months', { km, months });
    }

    if (km) {
        return trans('Every :km', { km });
    }

    return months ? trans('Every :months months', { months }) : '';
}
