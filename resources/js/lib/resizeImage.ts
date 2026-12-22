/**
 * A photo made ready for upload: turned upright (EXIF orientation), scaled so its long side is at most `maxSide`
 * pixels (never upscaled) and re-encoded as a JPEG, which also drops its EXIF data (location, camera). Transparent
 * areas become white. Rejects when the browser cannot decode the image.
 */
export async function resizeImage(
    file: File,
    maxSide = 1024,
    quality = 0.82,
): Promise<File> {
    const bitmap = await createImageBitmap(file, {
        imageOrientation: 'from-image',
    });

    try {
        const scale = Math.min(
            1,
            maxSide / Math.max(bitmap.width, bitmap.height),
        );
        const width = Math.max(1, Math.round(bitmap.width * scale));
        const height = Math.max(1, Math.round(bitmap.height * scale));

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;

        const context = canvas.getContext('2d');

        if (!context) {
            throw new Error('No 2D canvas context.');
        }

        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, width, height);
        context.drawImage(bitmap, 0, 0, width, height);

        const blob = await new Promise<Blob>((resolve, reject) =>
            canvas.toBlob(
                (result) =>
                    result
                        ? resolve(result)
                        : reject(new Error('The image could not be encoded.')),
                'image/jpeg',
                quality,
            ),
        );

        return new File([blob], 'photo.jpg', { type: 'image/jpeg' });
    } finally {
        bitmap.close();
    }
}
