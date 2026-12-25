<?php

namespace App\Modules\Weight\Enums;

/**
 * The pose of a progress photo.
 */
enum PhotoPose: string
{
    case Front = 'front';
    case Side = 'side';
    case Back = 'back';

    /**
     * Position in the display order (front, side, back).
     */
    public function order(): int
    {
        return match ($this) {
            self::Front => 0,
            self::Side => 1,
            self::Back => 2,
        };
    }
}
