/**
 * The one way a picked file is made ready for upload: every photo or PDF becomes a single JPEG, so the server, the
 * storage and the model only ever see JPEG (the server still checks the type and size itself).
 *
 * - An image the browser can decode (JPEG, PNG, WEBP, GIF's first frame, BMP, AVIF, and TIFF or HEIC where the
 *   browser supports them) is turned upright, scaled down and re-encoded, which also drops its EXIF data.
 * - A HEIC/HEIF photo the browser can't decode goes through a WASM decoder (heic-to), loaded only then.
 * - A PDF is rendered with pdfjs-dist, loaded only then: up to the first `maxPages` pages, stacked top to bottom.
 * - Anything else is refused.
 *
 * Nothing here touches `document` or `window` until a file is prepared, so the module is safe to import while the
 * page is server-rendered.
 */

/**
 * Why a file could not be used, or (`too-many-pages`, reported through `onNotice` and never thrown) a note about how
 * it was used.
 */
export type UploadReason =
    | 'unsupported'
    | 'unreadable'
    | 'too-many-pages'
    | 'too-large';

/** Thrown by prepareUpload with the reason the file could not be used. */
export class UploadError extends Error {
    constructor(readonly reason: UploadReason) {
        super(`The file could not be prepared for upload: ${reason}.`);
        this.name = 'UploadError';
    }
}

export interface PrepareUploadOptions {
    /**
     * `photo` (a meal) is sized for pictures; `document` (a receipt) is sized for text; `progress` (a body photo) keeps
     * more detail. A PDF is always a document.
     */
    purpose?: 'photo' | 'document' | 'progress';
    /** The most bytes the JPEG may have: the server's limit, 5 MB. */
    maxBytes?: number;
    /** The most PDF pages that are read; MAX_PDF_PAGES by default. */
    maxPages?: number;
    /** Told when the file was used only in part, e.g. a PDF with more than `maxPages` pages. */
    onNotice?: (reason: 'too-many-pages') => void;
}

/** The server's upload limit (`max:5120` kilobytes). */
export const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;

/** The most PDF pages read by default; the `too-many-pages` notice names this number. */
export const MAX_PDF_PAGES = 3;

const SIZING = {
    photo: { maxSide: 1024, quality: 0.82 },
    document: { maxSide: 2000, quality: 0.85 },
    progress: { maxSide: 1600, quality: 0.85 },
} as const;

/** The most a PDF page is enlarged (3 × 72 dpi = 216 dpi), so a small page does not become a huge image. */
const MAX_PDF_SCALE = 3;

/**
 * Stacked PDF pages may be up to twice as tall as one document image, so two A4 pages stay about 1,400 px wide and
 * receipt print stays legible; a third page shares that height.
 */
const PDF_STACK_MAX_SIDE = SIZING.document.maxSide * 2;

/** When the JPEG is too large: first lower the quality, then the size. */
const FALLBACK_QUALITIES = [0.7, 0.55];
const SHRINK_STEP = 0.75;
const SHRINK_ATTEMPTS = 3;

const IMAGE_EXTENSIONS = [
    'jpg',
    'jpeg',
    'jfif',
    'pjpeg',
    'png',
    'apng',
    'webp',
    'gif',
    'bmp',
    'avif',
    'tif',
    'tiff',
    'ico',
];
const HEIC_TYPES = [
    'image/heic',
    'image/heif',
    'image/heic-sequence',
    'image/heif-sequence',
];
const HEIC_BRANDS = [
    'heic',
    'heix',
    'heim',
    'heis',
    'hevc',
    'hevx',
    'mif1',
    'msf1',
];

/** How a picked file is read: a browser-decodable image, a HEIC/HEIF photo, a PDF, or nothing usable. */
export type UploadKind = 'image' | 'heic' | 'pdf' | 'unsupported';

/** The size of a PDF page at scale 1, in points. */
export interface PageSize {
    width: number;
    height: number;
}

/** One size tried when encoding the JPEG, with the qualities tried at that size, best first. */
export interface JpegAttempt {
    width: number;
    height: number;
    qualities: number[];
}

/**
 * Turns a picked photo or PDF into a JPEG `File` ready for upload. Rejects with an UploadError: `unsupported` for a
 * file that is not a photo or a PDF, `unreadable` when it can't be decoded (also an encrypted or broken PDF), and
 * `too-large` when even a smaller, lower-quality JPEG is over `maxBytes`.
 */
export async function prepareUpload(
    file: File,
    options: PrepareUploadOptions = {},
): Promise<File> {
    const maxBytes = options.maxBytes ?? MAX_UPLOAD_BYTES;
    const kind = await detectKind(file);

    if (kind === 'unsupported') {
        throw new UploadError('unsupported');
    }

    // A progress photo is a picture of a body, never a document.
    if (kind === 'pdf' && options.purpose === 'progress') {
        throw new UploadError('unsupported');
    }

    if (kind === 'pdf') {
        const { sheet, truncated } = await renderPdf(
            file,
            options.maxPages ?? MAX_PDF_PAGES,
        );

        try {
            const jpeg = await encodeJpeg(sheet, PDF_SIZING, maxBytes);

            // Only once the PDF was usable, so a failure never shows this note beside its error.
            if (truncated) {
                options.onNotice?.('too-many-pages');
            }

            return jpeg;
        } finally {
            sheet.width = 0;
            sheet.height = 0;
        }
    }

    const bitmap = await decodeImage(file, kind);

    try {
        return await encodeJpeg(
            bitmap,
            imageSizing(options.purpose ?? 'photo'),
            maxBytes,
        );
    } finally {
        bitmap.close();
    }
}

/** Reads the first bytes, since many browsers give a HEIC (and some a PDF) an empty or wrong MIME type. */
async function detectKind(file: File): Promise<UploadKind> {
    const head = new Uint8Array(await file.slice(0, 16).arrayBuffer());

    return fileKind(head, file.type, file.name);
}

/**
 * The kind of a file from its first bytes (`head`, at least 12 for the HEIC check), then its MIME type, then its
 * extension: a PDF or HEIC signature wins over a missing or wrong type; SVG is refused even though it is an image.
 */
export function fileKind(
    head: Uint8Array,
    mimeType: string,
    name: string,
): UploadKind {
    const ascii = (start: number, end: number) =>
        String.fromCharCode(...head.subarray(start, end));

    if (ascii(0, 5) === '%PDF-') {
        return 'pdf';
    }

    if (ascii(4, 8) === 'ftyp' && HEIC_BRANDS.includes(ascii(8, 12))) {
        return 'heic';
    }

    const type = mimeType.toLowerCase();
    const extension = name.toLowerCase().split('.').pop() ?? '';

    if (type === 'application/pdf' || extension === 'pdf') {
        return 'pdf';
    }

    if (
        HEIC_TYPES.includes(type) ||
        extension === 'heic' ||
        extension === 'heif'
    ) {
        return 'heic';
    }

    if (type === 'image/svg+xml' || extension === 'svg') {
        return 'unsupported';
    }

    if (type.startsWith('image/') || IMAGE_EXTENSIONS.includes(extension)) {
        return 'image';
    }

    return 'unsupported';
}

/** The browser's own decoder first (Safari reads HEIC), then, for HEIC only, the WASM decoder. */
async function decodeImage(file: File, kind: UploadKind): Promise<ImageBitmap> {
    try {
        return await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
    } catch {
        if (kind !== 'heic') {
            throw new UploadError('unreadable');
        }
    }

    try {
        const { heicTo } = await import('heic-to');

        return await heicTo({ blob: file, type: 'bitmap' });
    } catch {
        throw new UploadError('unreadable');
    }
}

/** Renders up to `maxPages` pages onto one white canvas, top to bottom, sized for a long side of SIZING.document. */
async function renderPdf(
    file: File,
    maxPages: number,
): Promise<{ sheet: HTMLCanvasElement; truncated: boolean }> {
    const [pdfjs, worker] = await Promise.all([
        // The legacy build polyfills the newest JS (e.g. Map.getOrInsertComputed) that the modern one needs natively.
        import('pdfjs-dist/legacy/build/pdf.mjs'),
        import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url'),
    ]);
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default;

    const task = pdfjs.getDocument({
        data: new Uint8Array(await file.arrayBuffer()),
    });

    try {
        // An encrypted PDF rejects here with a PasswordException, as no password is asked for.
        const pdf = await task.promise;

        const pages = await Promise.all(
            Array.from({ length: Math.min(pdf.numPages, maxPages) }, (_, i) =>
                pdf.getPage(i + 1),
            ),
        );
        const size = pdfSheetSize(
            pages.map((page) => page.getViewport({ scale: 1 })),
        );
        const scale = size.scale;

        const sheet = document.createElement('canvas');
        sheet.width = size.width;
        sheet.height = size.height;

        const context = sheet.getContext('2d');

        if (!context) {
            throw new Error('No 2D canvas context.');
        }

        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, sheet.width, sheet.height);

        let top = 0;

        for (const page of pages) {
            const viewport = page.getViewport({ scale });
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.floor(viewport.width));
            canvas.height = Math.max(1, Math.floor(viewport.height));

            await page.render({ canvas, viewport }).promise;
            context.drawImage(
                canvas,
                Math.floor((sheet.width - canvas.width) / 2),
                top,
            );
            top += canvas.height;
            canvas.width = 0;
            canvas.height = 0;
        }

        return { sheet, truncated: pdf.numPages > maxPages };
    } catch (error) {
        throw error instanceof UploadError
            ? error
            : new UploadError('unreadable');
    } finally {
        void task.destroy();
    }
}

/**
 * The scale and pixel size of the sheet the given PDF pages are stacked on: as wide as the widest page and as tall as
 * all of them. An average page gets a long side of at most SIZING.document.maxSide, the whole stack at most
 * PDF_STACK_MAX_SIDE tall, and no page is enlarged more than MAX_PDF_SCALE.
 */
export function pdfSheetSize(pages: PageSize[]): {
    scale: number;
    width: number;
    height: number;
} {
    const width = Math.max(...pages.map((page) => page.width));
    const height = pages.reduce((sum, page) => sum + page.height, 0);
    const scale = Math.min(
        MAX_PDF_SCALE,
        Math.min(SIZING.document.maxSide, PDF_STACK_MAX_SIDE / pages.length) /
            Math.max(width, height / pages.length),
    );

    return {
        scale,
        width: Math.max(1, Math.floor(width * scale)),
        height: Math.max(1, Math.floor(height * scale)),
    };
}

/** The sizing a PDF's stacked sheet is encoded with. */
export const PDF_SIZING = {
    ...SIZING.document,
    maxSide: PDF_STACK_MAX_SIDE,
} as const;

/** The sizing a meal photo (`photo`), a receipt image (`document`) or a progress photo (`progress`) is encoded with. */
export function imageSizing(purpose: 'photo' | 'document' | 'progress'): {
    maxSide: number;
    quality: number;
} {
    return SIZING[purpose];
}

/**
 * The sizes and qualities encodeJpeg tries, in order, for a source of `width` × `height`: its long side at most
 * `maxSide` (never enlarged), then SHRINK_STEP smaller each time, SHRINK_ATTEMPTS sizes in all. At each size the
 * quality is `quality`, then each of FALLBACK_QUALITIES below it.
 */
export function jpegAttempts(
    width: number,
    height: number,
    { maxSide, quality }: { maxSide: number; quality: number },
): JpegAttempt[] {
    const longSide = Math.max(width, height);
    const qualities = [
        quality,
        ...FALLBACK_QUALITIES.filter((f) => f < quality),
    ];
    const attempts: JpegAttempt[] = [];
    let side = Math.min(maxSide, longSide);

    for (let attempt = 0; attempt < SHRINK_ATTEMPTS; attempt++) {
        const scale = side / longSide;
        attempts.push({
            width: Math.max(1, Math.round(width * scale)),
            height: Math.max(1, Math.round(height * scale)),
            qualities,
        });
        side = Math.round(side * SHRINK_STEP);
    }

    return attempts;
}

/**
 * Draws the source onto a white canvas with its long side at most `maxSide` (never enlarged) and encodes a JPEG. When
 * that is over `maxBytes` it tries lower qualities, then a smaller size, and only then gives up with `too-large`.
 */
async function encodeJpeg(
    source: ImageBitmap | HTMLCanvasElement,
    sizing: { maxSide: number; quality: number },
    maxBytes: number,
): Promise<File> {
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');

    if (!context) {
        throw new UploadError('unreadable');
    }

    try {
        for (const attempt of jpegAttempts(
            source.width,
            source.height,
            sizing,
        )) {
            canvas.width = attempt.width;
            canvas.height = attempt.height;

            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(source, 0, 0, canvas.width, canvas.height);

            for (const q of attempt.qualities) {
                const blob = await toBlob(canvas, q);

                if (blob.size <= maxBytes) {
                    return new File([blob], 'photo.jpg', {
                        type: 'image/jpeg',
                    });
                }
            }
        }
    } finally {
        canvas.width = 0;
        canvas.height = 0;
    }

    throw new UploadError('too-large');
}

function toBlob(canvas: HTMLCanvasElement, quality: number): Promise<Blob> {
    return new Promise((resolve, reject) =>
        canvas.toBlob(
            (blob) =>
                blob ? resolve(blob) : reject(new UploadError('unreadable')),
            'image/jpeg',
            quality,
        ),
    );
}
