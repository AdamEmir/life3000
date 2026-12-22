<?php

namespace App\Modules\Llm\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Keeps meal and receipt photos on the configured disk, under users/{id}/{folder}/.
 */
class PhotoStore
{
    /**
     * Store an uploaded photo and return its path on the disk.
     */
    public function store(int $userId, UploadedFile $photo, string $folder): string
    {
        $name = Str::uuid()->toString().'.'.($photo->guessExtension() ?? 'jpg');

        return (string) $this->disk()->putFileAs("users/{$userId}/{$folder}", $photo, $name);
    }

    /**
     * The stored photo as a data: URL for the model.
     */
    public function dataUrl(string $path): string
    {
        $mime = $this->disk()->mimeType($path) ?: 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode((string) $this->disk()->get($path));
    }

    /**
     * Serve the photo inline, never cached and never sniffed.
     */
    public function response(string $path): StreamedResponse
    {
        return $this->disk()->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    /**
     * Whether the photo file is on the disk.
     */
    public function exists(string $path): bool
    {
        return $this->disk()->exists($path);
    }

    /**
     * Delete one photo; nothing happens for null.
     */
    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            $this->disk()->delete($path);
        }
    }

    /**
     * Delete every photo of a user.
     */
    public function deleteAllFor(int $userId): void
    {
        $this->disk()->deleteDirectory("users/{$userId}");
    }

    /**
     * The photo disk.
     *
     * @return Filesystem
     */
    private function disk()
    {
        return Storage::disk((string) config('llm.photo_disk'));
    }
}
