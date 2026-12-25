<?php

use App\Modules\Admin\Services\AppHealth;
use App\Modules\Insights\Models\Insight;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Models\LlmRequest;
use App\Modules\Reminders\Models\InboxItem;
use App\Modules\Reminders\Models\PushFailure;
use App\Modules\Reminders\Models\SentReminder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// AI estimate drafts hold user content: drop them (and unsaved photos) after llm.draft_ttl_hours; the reminder
// send-once log after reminders.log_ttl_days; weekly insights after insights.keep_weeks; the AI call log after 90 days; push failures after 30; bell items after reminders.inbox_ttl_days.
Schedule::command('model:prune', ['--model' => [LlmDraft::class, SentReminder::class, Insight::class, LlmRequest::class, PushFailure::class, InboxItem::class]])
    ->daily()
    ->onSuccess(fn () => Cache::forever(AppHealth::cacheKey('model:prune'), now()->toIso8601String()));

// Queue due web push reminders; each user's windows are in their own time zone, so this runs all day.
Schedule::command('reminders:dispatch')->everyFifteenMinutes()->withoutOverlapping(14)->onOneServer()
    ->onSuccess(fn () => Cache::forever(AppHealth::cacheKey('reminders:dispatch'), now()->toIso8601String()));

// Queue the weekly insights due now; each user's Monday 06:00 is in their own time zone, so this runs every hour.
Schedule::command('insights:generate')->hourly()->withoutOverlapping(55)->onOneServer()
    ->onSuccess(fn () => Cache::forever(AppHealth::cacheKey('insights:generate'), now()->toIso8601String()));
