import { describe, expect, it } from 'vite-plus/test';
import {
    fileKind,
    imageSizing,
    jpegAttempts,
    MAX_PDF_PAGES,
    PDF_SIZING,
    pdfSheetSize,
    prepareUpload,
    UploadError,
} from '@/lib/prepareUpload';

/** The first bytes of a file: `ascii` placed at `offset`, zeros elsewhere. */
function head(ascii: string, offset = 0, length = 16): Uint8Array {
    const bytes = new Uint8Array(length);
    for (let i = 0; i < ascii.length; i++) {
        bytes[offset + i] = ascii.charCodeAt(i);
    }

    return bytes;
}

/** An ISO-BMFF header (as in HEIC and MP4): box size, "ftyp", then the major brand. */
function ftyp(brand: string): Uint8Array {
    const bytes = head(`ftyp${brand}`, 4);
    bytes[3] = 0x18;

    return bytes;
}

const NO_SIGNATURE = new Uint8Array(16);
const JPEG_START = new Uint8Array(16);
JPEG_START.set([0xff, 0xd8, 0xff, 0xe0]);

/** A4 at 72 dpi, as pdf.js reports it at scale 1. */
const A4 = { width: 595.28, height: 841.89 };

describe('fileKind', () => {
    it('reads a HEIC photo from its bytes when the browser gives no MIME type', () => {
        for (const brand of ['heic', 'heix', 'mif1', 'msf1', 'hevc']) {
            expect(fileKind(ftyp(brand), '', 'IMG_0001')).toBe('heic');
        }
        expect(
            fileKind(ftyp('heic'), 'application/octet-stream', 'photo.bin'),
        ).toBe('heic');
    });

    it('does not take every ftyp file for a HEIC', () => {
        // An MP4 video has the same box but another brand.
        expect(fileKind(ftyp('isom'), '', 'clip.mp4')).toBe('unsupported');
        expect(fileKind(ftyp('isom'), 'video/mp4', 'clip.mp4')).toBe(
            'unsupported',
        );
    });

    it('reads a HEIC from its MIME type or extension without a signature', () => {
        expect(fileKind(NO_SIGNATURE, 'image/heif', 'x')).toBe('heic');
        expect(fileKind(NO_SIGNATURE, 'image/HEIC-sequence', 'x')).toBe('heic');
        expect(fileKind(NO_SIGNATURE, '', 'IMG_0001.HEIC')).toBe('heic');
        expect(fileKind(NO_SIGNATURE, '', 'photo.heif')).toBe('heic');
    });

    it('reads a PDF from its signature, whatever its name and type', () => {
        expect(fileKind(head('%PDF-1.7'), '', 'scan')).toBe('pdf');
        expect(fileKind(head('%PDF-1.4'), 'image/jpeg', 'receipt.jpg')).toBe(
            'pdf',
        );
    });

    it('reads a PDF from its MIME type or extension', () => {
        expect(fileKind(NO_SIGNATURE, 'application/pdf', 'x')).toBe('pdf');
        expect(fileKind(NO_SIGNATURE, '', 'Receipt.PDF')).toBe('pdf');
    });

    it('needs the whole PDF signature', () => {
        expect(fileKind(head('%PDF'), '', 'notes.txt')).toBe('unsupported');
    });

    it('reads images from their MIME type or a known extension', () => {
        expect(fileKind(JPEG_START, 'image/jpeg', 'x')).toBe('image');
        expect(fileKind(NO_SIGNATURE, 'image/webp', 'x')).toBe('image');
        expect(fileKind(NO_SIGNATURE, '', 'IMG_1234.JPG')).toBe('image');
        expect(fileKind(NO_SIGNATURE, '', 'scan.tiff')).toBe('image');
        expect(fileKind(NO_SIGNATURE, 'image/x-unknown', 'x')).toBe('image');
    });

    it('refuses SVG, text and files without a known type or extension', () => {
        expect(fileKind(head('<svg'), 'image/svg+xml', 'logo.svg')).toBe(
            'unsupported',
        );
        expect(fileKind(head('<svg'), '', 'logo.svg')).toBe('unsupported');
        expect(fileKind(head('hello'), 'text/plain', 'notes.txt')).toBe(
            'unsupported',
        );
        expect(fileKind(NO_SIGNATURE, '', 'notes.txt')).toBe('unsupported');
        expect(fileKind(NO_SIGNATURE, '', 'README')).toBe('unsupported');
        expect(fileKind(new Uint8Array(0), '', '')).toBe('unsupported');
    });
});

describe('prepareUpload', () => {
    it('loads without a DOM, so it is safe during server rendering', () => {
        expect(typeof document).toBe('undefined');
        expect(typeof window).toBe('undefined');
    });

    it('refuses a .txt file as unsupported before touching a canvas', async () => {
        const file = new File(['just some notes'], 'notes.txt', {
            type: 'text/plain',
        });

        const error = await prepareUpload(file).catch((e: unknown) => e);

        expect(error).toBeInstanceOf(UploadError);
        expect((error as UploadError).reason).toBe('unsupported');
        expect((error as UploadError).name).toBe('UploadError');
    });

    it('reads at most 3 PDF pages by default, a number the page-limit notice can show', () => {
        expect(MAX_PDF_PAGES).toBe(3);
    });
});

describe('pdfSheetSize', () => {
    it('gives one A4 page a long side of 2,000 px', () => {
        const sheet = pdfSheetSize([A4]);

        // Floating point floors 1,999.99… to 1,999: a pixel short of the 2,000 px aim.
        expect(sheet).toEqual({
            scale: 2000 / A4.height,
            width: 1414,
            height: 1999,
        });
        expect(Math.abs(sheet.width - 1412)).toBeLessThanOrEqual(3);
        expect(Math.abs(sheet.height - 2000)).toBeLessThanOrEqual(1);
    });

    it('keeps two A4 pages as wide as one, stacked 4,000 px tall', () => {
        const sheet = pdfSheetSize([A4, A4]);

        expect(sheet).toEqual({
            scale: 2000 / A4.height,
            width: 1414,
            height: 3999,
        });
        expect(Math.abs(sheet.width - 1412)).toBeLessThanOrEqual(3);
        expect(Math.abs(sheet.height - 4000)).toBeLessThanOrEqual(1);
    });

    it('narrows three A4 pages so the stack stays 4,000 px tall', () => {
        const sheet = pdfSheetSize([A4, A4, A4]);

        expect(sheet.width).toBe(942);
        expect(sheet.height).toBe(4000);
        expect(sheet.scale).toBeCloseTo(4000 / 3 / A4.height, 10);
        expect(Math.abs(sheet.width - 943)).toBeLessThanOrEqual(1);
    });

    it('never enlarges a small page more than 3 times', () => {
        expect(pdfSheetSize([{ width: 200, height: 100 }])).toEqual({
            scale: 3,
            width: 600,
            height: 300,
        });
    });

    it('is as wide as the widest page and as tall as all of them', () => {
        const sheet = pdfSheetSize([
            A4,
            { width: A4.height, height: A4.width },
        ]);

        expect(sheet.width).toBe(Math.floor(A4.height * sheet.scale));
        expect(sheet.height).toBe(
            Math.floor((A4.height + A4.width) * sheet.scale),
        );
        expect(Math.max(sheet.width, sheet.height)).toBeLessThanOrEqual(4000);
    });

    it('keeps the sheet at least 1 px', () => {
        expect(pdfSheetSize([{ width: 0.1, height: 0.1 }])).toEqual({
            scale: 3,
            width: 1,
            height: 1,
        });
    });

    it('keeps the stacked sheet within the PDF encode size, so encoding never shrinks it first', () => {
        for (const pages of [[A4], [A4, A4], [A4, A4, A4]]) {
            const sheet = pdfSheetSize(pages);
            const [first] = jpegAttempts(sheet.width, sheet.height, PDF_SIZING);

            expect(first).toEqual({
                width: sheet.width,
                height: sheet.height,
                qualities: [0.85, 0.7, 0.55],
            });
        }
    });
});

describe('jpegAttempts (the too-large fallback)', () => {
    it('scales a phone photo to 1,024 px, then lowers the quality, then shrinks by a quarter twice', () => {
        expect(jpegAttempts(4032, 3024, imageSizing('photo'))).toEqual([
            { width: 1024, height: 768, qualities: [0.82, 0.7, 0.55] },
            { width: 768, height: 576, qualities: [0.82, 0.7, 0.55] },
            { width: 576, height: 432, qualities: [0.82, 0.7, 0.55] },
        ]);
    });

    it('sizes a receipt image to 2,000 px with the document quality', () => {
        expect(jpegAttempts(1500, 4000, imageSizing('document'))).toEqual([
            { width: 750, height: 2000, qualities: [0.85, 0.7, 0.55] },
            { width: 563, height: 1500, qualities: [0.85, 0.7, 0.55] },
            { width: 422, height: 1125, qualities: [0.85, 0.7, 0.55] },
        ]);
    });

    it('never enlarges a small image, but still shrinks it when it is too large', () => {
        expect(jpegAttempts(500, 300, imageSizing('photo'))).toEqual([
            { width: 500, height: 300, qualities: [0.82, 0.7, 0.55] },
            { width: 375, height: 225, qualities: [0.82, 0.7, 0.55] },
            { width: 281, height: 169, qualities: [0.82, 0.7, 0.55] },
        ]);
    });

    it('only tries fallback qualities below the starting one', () => {
        expect(
            jpegAttempts(100, 100, { maxSide: 100, quality: 0.7 })[0].qualities,
        ).toEqual([0.7, 0.55]);
        expect(
            jpegAttempts(100, 100, { maxSide: 100, quality: 0.5 })[0].qualities,
        ).toEqual([0.5]);
    });

    it('keeps every side at least 1 px', () => {
        expect(jpegAttempts(4000, 1, imageSizing('photo'))).toEqual([
            { width: 1024, height: 1, qualities: [0.82, 0.7, 0.55] },
            { width: 768, height: 1, qualities: [0.82, 0.7, 0.55] },
            { width: 576, height: 1, qualities: [0.82, 0.7, 0.55] },
        ]);
    });

    it('sizes a progress photo to 1,600 px with quality 0.85', () => {
        expect(jpegAttempts(4032, 3024, imageSizing('progress'))[0]).toEqual({
            width: 1600,
            height: 1200,
            qualities: [0.85, 0.7, 0.55],
        });
    });

    it('refuses a PDF as a progress photo', async () => {
        const pdf = new File(['%PDF-1.4'], 'scan.pdf', {
            type: 'application/pdf',
        });

        await expect(
            prepareUpload(pdf, { purpose: 'progress' }),
        ).rejects.toMatchObject({ reason: 'unsupported' });
    });
});
