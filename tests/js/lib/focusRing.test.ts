/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vite-plus/test';

const css = readFileSync('resources/css/app.css', 'utf8');

const appSources = import.meta.glob<string>('/resources/js/**/*.{vue,ts}', {
    query: '?raw',
    import: 'default',
    eager: true,
});
const SURFACES = [
    '--background',
    '--card',
    '--popover',
    '--muted',
    '--sidebar',
];

function block(selector: string): string {
    const start = css.indexOf(`${selector} {`);
    const end = css.indexOf('\n}', start);

    return css.slice(start, end);
}

function token(scope: string, name: string): string {
    const match = block(scope).match(
        new RegExp(`${name}:\\s*(#[0-9a-fA-F]{6})\\b`),
    );

    if (!match) {
        throw new Error(`${name} is not a hex value in ${scope}`);
    }

    return match[1];
}

function luminance(hex: string): number {
    const [r, g, b] = [1, 3, 5].map((i) => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255;

        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a: string, b: string): number {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);

    return (hi + 0.05) / (lo + 0.05);
}

describe('focus ring', () => {
    it.each([
        ['light', ':root'],
        ['dark', '.dark'],
    ])('keeps the focus ring at 3:1 on every %s surface', (_mode, scope) => {
        const ring = token(scope, '--ring');

        for (const surface of SURFACES) {
            expect(
                contrast(ring, token(scope, surface)),
                `${surface} in ${scope}`,
            ).toBeGreaterThanOrEqual(3);
        }
    });

    it('uses the full-strength ring across the app', () => {
        const offenders = Object.entries(appSources)
            .filter(([, source]) => /(?:ring|outline)-ring\/\d+/.test(source))
            .map(([file]) => file);

        expect(Object.keys(appSources).length).toBeGreaterThan(0);

        expect(offenders).toEqual([]);
    });
});
