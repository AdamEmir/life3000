<?php

namespace App\Modules\Weight\Services;

use App\Modules\Weight\Data\StoredPhoto;
use App\Modules\Weight\Exceptions\UnreadablePhoto;
use GdImage;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Re-encodes, encrypts and stores progress photos on the private disk, and decrypts them for the owner.
 *
 * An upload is decoded and re-drawn with GD (so EXIF/GPS and any hidden payload are dropped, orientation is applied
 * and nothing is enlarged), then each JPEG is encrypted with the app key (Crypt) before it touches the disk. Nothing
 * here ever makes a URL: files are only readable through response().
 */
class ProgressPhotoStore
{
    public const DISK = 'local';

    public const MAX_SIDE = 1600;

    public const THUMB_SIDE = 400;

    public const QUALITY = 85;

    public const THUMB_QUALITY = 80;

    /** Longest accepted input side; refused before GD decodes anything. */
    private const MAX_INPUT_SIDE = 4096;

    /** Memory GD needs to decode and rotate a 4096 px image; raised only when the limit is lower. */
    private const MEMORY_LIMIT_MB = 512;

    /**
     * Re-encode an upload and store a full-size and a thumbnail file, both encrypted.
     *
     * @throws UnreadablePhoto when the file is not a JPEG/PNG/WebP, is too large to decode safely or will not decode
     */
    public function store(int $userId, UploadedFile $file): StoredPhoto
    {
        $source = $file->getRealPath();
        $info = $source === false ? false : @getimagesize($source);

        // Dimensions are read from the header first: nothing is decoded until they are known to be safe.
        if ($info === false
            || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $info[0] < 1 || $info[1] < 1
            || $info[0] > self::MAX_INPUT_SIDE || $info[1] > self::MAX_INPUT_SIDE) {
            throw new UnreadablePhoto('Unsupported or oversized image.');
        }

        $this->allowMemory();

        $bytes = file_get_contents($source);
        $image = $bytes === false ? false : $this->quietly(fn () => imagecreatefromstring($bytes));
        unset($bytes);

        if (! $image instanceof GdImage) {
            throw new UnreadablePhoto('The image could not be decoded.');
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            $image = $this->oriented($image, $this->orientation($source));
        }

        $full = $this->fit($image, self::MAX_SIDE);
        unset($image);
        $thumb = $this->fit($full, self::THUMB_SIDE);

        $width = imagesx($full);
        $height = imagesy($full);
        $fullBytes = $this->jpeg($full, self::QUALITY);
        $thumbBytes = $this->jpeg($thumb, self::THUMB_QUALITY);

        $disk = Storage::disk(self::DISK);
        $path = "users/{$userId}/progress/".Str::uuid().'.enc';
        $thumbPath = "users/{$userId}/progress/".Str::uuid().'.enc';

        try {
            // The disk is configured not to throw, so a full or read-only disk answers false: treat it as a failure.
            if (! $disk->put($path, Crypt::encryptString($fullBytes)) || ! $disk->put($thumbPath, Crypt::encryptString($thumbBytes))) {
                throw new RuntimeException('Progress photo files could not be written.');
            }
        } catch (\Throwable $e) {
            $this->delete($path, $thumbPath);

            throw $e;
        }

        return new StoredPhoto($path, $thumbPath, $width, $height);
    }

    /**
     * Decrypt a stored file into an image response that is never cached or sniffed.
     *
     * @throws DecryptException when the file cannot be decrypted
     */
    public function response(string $path): Response
    {
        $jpeg = Crypt::decryptString(Storage::disk(self::DISK)->get($path));

        return new Response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Content-Disposition' => 'inline',
        ]);
    }

    /**
     * Whether the encrypted file is on the disk.
     */
    public function exists(string $path): bool
    {
        return Storage::disk(self::DISK)->exists($path);
    }

    /**
     * Delete files; null and missing paths are ignored.
     */
    public function delete(?string ...$paths): void
    {
        $paths = array_values(array_filter($paths));

        if ($paths !== [] && ! Storage::disk(self::DISK)->delete($paths)) {
            // Count only: paths never go to the log.
            Log::warning('Progress photo files could not be deleted.', ['files' => count($paths)]);
        }
    }

    /**
     * Delete every progress file of a user (this folder only).
     */
    public function deleteAllFor(int $userId): void
    {
        if (! Storage::disk(self::DISK)->deleteDirectory("users/{$userId}/progress")) {
            Log::warning('Progress photo folder could not be deleted.', ['user_id' => $userId]);
        }
    }

    /**
     * EXIF Orientation of a JPEG (1 when absent or unreadable).
     */
    private function orientation(string $file): int
    {
        $exif = $this->quietly(fn () => function_exists('exif_read_data') ? exif_read_data($file, 'IFD0') : false);
        $value = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;

        return is_int($value) && $value >= 1 && $value <= 8 ? $value : 1;
    }

    /**
     * Rotate or flip so the picture is upright for the given EXIF orientation.
     */
    private function oriented(GdImage $image, int $orientation): GdImage
    {
        // imagerotate turns counter-clockwise; -90 is a quarter turn clockwise.
        $turn = fn (GdImage $im, int $angle): GdImage => imagerotate($im, $angle, 0) ?: $im;

        switch ($orientation) {
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $image = $turn($image, 180);
                break;
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                break;
            case 5:
                $image = $turn($image, 90);
                imageflip($image, IMG_FLIP_VERTICAL);
                break;
            case 6:
                $image = $turn($image, -90);
                break;
            case 7:
                $image = $turn($image, -90);
                imageflip($image, IMG_FLIP_VERTICAL);
                break;
            case 8:
                $image = $turn($image, 90);
                break;
        }

        return $image;
    }

    /**
     * Draw the image on a white canvas, scaled down so its longer side is at most $max (never enlarged).
     */
    private function fit(GdImage $image, int $max): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);
        $newWidth = $longest > $max ? max(1, (int) round($width * $max / $longest)) : $width;
        $newHeight = $longest > $max ? max(1, (int) round($height * $max / $longest)) : $height;

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }

    /**
     * Encode as baseline JPEG bytes.
     */
    private function jpeg(GdImage $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    /**
     * Raise the memory limit for the decode when it is lower than needed (never lowers it).
     */
    private function allowMemory(): void
    {
        $limit = ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }

        $bytes = (int) $limit * match (strtolower(substr($limit, -1))) {
            'g' => 1024 ** 3,
            'm' => 1024 ** 2,
            'k' => 1024,
            default => 1,
        };

        if ($bytes < self::MEMORY_LIMIT_MB * 1024 ** 2) {
            ini_set('memory_limit', self::MEMORY_LIMIT_MB.'M');
        }
    }

    /**
     * Run a GD/EXIF call that warns on broken input without the warning turning into an exception or a log line.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function quietly(callable $call): mixed
    {
        set_error_handler(fn () => true);

        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }
}
