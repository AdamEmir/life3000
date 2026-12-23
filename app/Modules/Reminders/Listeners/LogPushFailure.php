<?php

namespace App\Modules\Reminders\Listeners;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\Events\NotificationFailed;

/**
 * Logs a failed push without the endpoint path or keys: only the push service host, the status and a scrubbed reason.
 */
class LogPushFailure
{
    /**
     * Writes one warning for the failed push.
     *
     * @param  NotificationFailed  $event  The failure reported by the web push channel.
     */
    public function handle(NotificationFailed $event): void
    {
        $reason = preg_replace('#https?://\S+#i', '[url]', $event->report->getReason()) ?? '';

        Log::warning('Web push failed', [
            'host' => parse_url($event->report->getEndpoint(), PHP_URL_HOST) ?: null,
            'status' => $event->report->getResponse()?->getStatusCode(),
            'expired' => $event->report->isSubscriptionExpired(),
            'reason' => Str::limit($reason, 200, ''),
        ]);
    }
}
