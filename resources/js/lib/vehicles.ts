import { trans, transChoice } from 'laravel-vue-i18n';
import { formatDate, formatKm } from '@/lib/format';
import type { RoadTax, UpcomingService } from '@/types/vehicles';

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
                transChoice(
                    '{1} :count day late|[2,*] :count days late',
                    -service.daysLeft,
                ),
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

/** How often a service is due: "Every 10,000 km or 6 months", "Every 1 month" or "Every 10,000 km". */
export function intervalText(service: UpcomingService, locale: string): string {
    const km =
        service.intervalKm !== null
            ? formatKm(service.intervalKm, locale)
            : null;
    const months = service.intervalMonths;

    if (km && months !== null) {
        return transChoice(
            '{1} Every :km or :count month|[2,*] Every :km or :count months',
            months,
            { km },
        );
    }

    if (km) {
        return trans('Every :km', { km });
    }

    return months !== null
        ? transChoice(
              '{1} Every :count month|[2,*] Every :count months',
              months,
          )
        : '';
}

/** The renewal date suggested after a road tax renewal: the same day next year (29 Feb becomes 28 Feb). */
export function renewalDate(ymd: string): string {
    const [year, month, day] = ymd.split('-').map(Number);
    const leapDay = month === 2 && day === 29;

    return [
        String(year + 1).padStart(4, '0'),
        String(month).padStart(2, '0'),
        String(leapDay ? 28 : day).padStart(2, '0'),
    ].join('-');
}

/** The road tax badge text, never colour alone: "Road tax expires in 12 days", "Road tax expired", and so on; empty when no date is set. */
export function roadTaxText(roadTax: RoadTax): string {
    if (roadTax.status === 'not_set') {
        return '';
    }

    if (roadTax.status === 'expired') {
        return trans('Road tax expired');
    }

    if (roadTax.status === 'expiring_soon' && roadTax.daysLeft !== null) {
        if (roadTax.daysLeft === 0) {
            return trans('Road tax expires today');
        }

        if (roadTax.daysLeft === 1) {
            return trans('Road tax expires tomorrow');
        }

        return trans('Road tax expires in :days days', {
            days: String(roadTax.daysLeft),
        });
    }

    return trans('Road tax valid');
}
