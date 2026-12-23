<?php

use App\Modules\Insights\Models\Insight;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Models\LlmRequest;
use App\Modules\Reminders\Models\SentReminder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// AI estimate drafts hold user content: drop them (and unsaved photos) after llm.draft_ttl_hours; the reminder
// send-once log after reminders.log_ttl_days; weekly insights after insights.keep_weeks; the AI call log after 90 days.
Schedule::command('model:prune', ['--model' => [LlmDraft::class, SentReminder::class, Insight::class, LlmRequest::class]])->daily();

// Queue due web push reminders; each user's windows are in their own time zone, so this runs all day.
Schedule::command('reminders:dispatch')->everyFifteenMinutes()->withoutOverlapping(14)->onOneServer();

// Queue the weekly insights due now; each user's Monday 06:00 is in their own time zone, so this runs every hour.
Schedule::command('insights:generate')->hourly()->withoutOverlapping(55)->onOneServer();
