<?php

namespace App\Modules\Weight\Data;

use App\Modules\Weight\Models\ProgressPhoto;

/**
 * One progress photo as the Photos page sees it. Never carries a file path: images load through the image route.
 */
final readonly class ProgressPhotoData
{
    /**
     * @param  int  $id  Photo id (image and delete routes)
     * @param  string  $takenOn  Y-m-d
     * @param  string  $pose  front, side or back
     * @param  int  $width  Full-size width, reserves space while loading
     * @param  int  $height  Full-size height
     * @param  int  $version  Last change as a Unix timestamp: a retake keeps the id, so it busts the image cache key
     * @param  float|null  $weightKg  Weight nearest the date (within 3 days)
     * @param  float|null  $waistCm  Waist nearest the date (within 3 days)
     */
    public function __construct(
        public int $id,
        public string $takenOn,
        public string $pose,
        public int $width,
        public int $height,
        public int $version,
        public ?float $weightKg,
        public ?float $waistCm,
    ) {}

    /**
     * Build from a stored photo and the readings near its date.
     */
    public static function fromModel(ProgressPhoto $photo, ?ReadingsOnDate $readings): self
    {
        return new self(
            $photo->id,
            $photo->taken_on->toDateString(),
            $photo->pose->value,
            $photo->width,
            $photo->height,
            $photo->updated_at->getTimestamp(),
            $readings?->weightKg,
            $readings?->waistCm,
        );
    }
}
