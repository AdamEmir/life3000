<?php

namespace App\Modules\Reminders\Data;

use App\Models\User;
use Illuminate\Support\Facades\Date;
use NotificationChannels\WebPush\PushSubscription;

/**
 * One registered device as shown in Settings. Never carries the endpoint or keys, only a hash to tell devices apart.
 */
final readonly class PushDeviceData
{
    /**
     * @param  string  $endpointHash  sha256 of the endpoint, to recognise this browser's own device client-side
     * @param  string  $addedOn  Y-m-d in the user's time zone
     */
    public function __construct(
        public int $id,
        public string $label,
        public string $endpointHash,
        public string $addedOn,
    ) {}

    /**
     * Build from a subscription row, dating it in the user's zone.
     */
    public static function fromSubscription(PushSubscription $subscription, User $user): self
    {
        return new self(
            (int) $subscription->getKey(),
            (string) ($subscription->getAttribute('device_label') ?: __('Unknown browser')),
            hash('sha256', $subscription->endpoint),
            Date::parse($subscription->getAttribute('created_at'))->setTimezone($user->timezone)->format('Y-m-d'),
        );
    }
}
