<?php

namespace App\Modules\Weight\Data;

/**
 * The result of storing an upload: where the two encrypted files are and the size of the full one.
 */
final readonly class StoredPhoto
{
    /**
     * @param  string  $path  Encrypted full-size file on the private disk
     * @param  string  $thumbPath  Encrypted thumbnail on the private disk
     * @param  int  $width  Full-size width in pixels
     * @param  int  $height  Full-size height in pixels
     */
    public function __construct(
        public string $path,
        public string $thumbPath,
        public int $width,
        public int $height,
    ) {}
}
