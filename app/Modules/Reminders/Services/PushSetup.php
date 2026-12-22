<?php

namespace App\Modules\Reminders\Services;

/**
 * Tells whether web push is configured (VAPID keys present) and exposes the public key for the browser.
 */
class PushSetup
{
    /**
     * Whether both VAPID keys are set.
     */
    public function available(): bool
    {
        return filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key'));
    }

    /**
     * The VAPID public key the browser subscribes with, or null when push is not available.
     */
    public function publicKey(): ?string
    {
        return $this->available() ? (string) config('webpush.vapid.public_key') : null;
    }
}
