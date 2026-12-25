import { formatCm } from '@/lib/format';
import type { MeasurementSite, WaistHeightBand } from '@/types/weight';

/** Every site, in the order the page shows them. */
export const SITES: readonly MeasurementSite[] = [
    'waist',
    'hip',
    'chest',
    'arm',
    'neck',
    'thigh',
];

/** The sites that sit in the form without opening "More sites". */
export const PRIMARY_SITES: readonly MeasurementSite[] = [
    'waist',
    'hip',
    'chest',
    'arm',
];

/** A change in cm with its sign ("-3.5 cm", "+1.0 cm", "0.0 cm"); "–" when there is none. */
export function cmChange(changeCm: number | null, locale: string): string {
    if (changeCm === null) {
        return '–';
    }

    const sign = changeCm > 0 ? '+' : '';

    return `${sign}${formatCm(changeCm, locale)} cm`;
}

const BAND_LABELS: Record<WaistHeightBand, string> = {
    low: 'Below the usual range',
    healthy: 'Healthy range',
    increased: 'Increased risk',
    high: 'High risk',
};

/** The translation key for a waist-to-height band. */
export function bandLabel(band: WaistHeightBand): string {
    return BAND_LABELS[band];
}

const SITE_LABELS: Record<MeasurementSite, string> = {
    waist: 'Waist',
    hip: 'Hip',
    chest: 'Chest',
    arm: 'Arm',
    neck: 'Neck',
    thigh: 'Thigh',
};

/** The translation key for a site's name. */
export function siteLabel(site: MeasurementSite): string {
    return SITE_LABELS[site];
}

/** The field name a site is sent under (waist -> waist_cm). */
export function siteField(site: MeasurementSite): string {
    return `${site}_cm`;
}
