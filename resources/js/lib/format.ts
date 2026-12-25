/**
 * Format a Y-m-d date for display in the user's locale. The date is parsed
 * as a local calendar day, so no timezone shift can move it to another day.
 */
export function formatDate(
    ymd: string,
    locale: string,
    options: Intl.DateTimeFormatOptions = {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    },
): string {
    const [year, month, day] = ymd.split('-').map(Number);

    return new Intl.DateTimeFormat(locale, options).format(
        new Date(year, month - 1, day),
    );
}

/** Format a kilogram value with one to two decimals ("72.4", "72.45"). */
export function formatKg(value: number | string, locale: string): string {
    return new Intl.NumberFormat(locale, {
        minimumFractionDigits: 1,
        maximumFractionDigits: 2,
    }).format(Number(value));
}

/** Format a length in centimetres with exactly one decimal ("84.5", "84.0"). */
export function formatCm(value: number | string, locale: string): string {
    return new Intl.NumberFormat(locale, {
        minimumFractionDigits: 1,
        maximumFractionDigits: 1,
    }).format(Number(value));
}

/** Format a distance in whole kilometres, grouped ("45,000 km"). */
export function formatKm(km: number, locale: string): string {
    return `${new Intl.NumberFormat(locale, { maximumFractionDigits: 0 }).format(km)} km`;
}

/** Format a ringgit amount the Malaysian way ("RM 1,250.50"), in the user's language. */
export function formatMoney(amount: number, locale: string): string {
    return new Intl.NumberFormat(`${locale}-MY`, {
        style: 'currency',
        currency: 'MYR',
    }).format(amount);
}
