<?php

namespace App\Modules\Reminders\Listeners;

use App\Modules\Reminders\Models\PushFailure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\Events\NotificationFailed;
use Throwable;

/**
 * Logs a failed push, and keeps a row for the admin health page, without the endpoint path or keys: only the push
 * service host, the status and a scrubbed reason.
 */
class LogPushFailure
{
    /**
     * Writes one warning and one push_failures row for the failed push.
     *
     * @param  NotificationFailed  $event  The failure reported by the web push channel.
     */
    public function handle(NotificationFailed $event): void
    {
        $reason = preg_replace('#https?://\S+#i', '[url]', $event->report->getReason()) ?? '';

        $context = [
            'host' => parse_url($event->report->getEndpoint(), PHP_URL_HOST) ?: null,
            'status' => $event->report->getResponse()?->getStatusCode(),
            'expired' => $event->report->isSubscriptionExpired(),
            'reason' => Str::limit($reason, 200, ''),
        ];

        Log::warning('Web push failed', $context);

        try {
            PushFailure::query()->create($context);
        } catch (Throwable $e) {
            // A logging aid must never break the send path.
            report($e);
        }
    }
}
