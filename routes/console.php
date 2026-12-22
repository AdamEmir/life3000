<?php

use App\Modules\Llm\Models\LlmDraft;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// AI estimate drafts hold user content: drop them (and unsaved photos) after llm.draft_ttl_hours.
Schedule::command('model:prune', ['--model' => [LlmDraft::class]])->daily();
