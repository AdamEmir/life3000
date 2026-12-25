<?php

use App\Modules\Insights\Reminders\WeeklyInsightReady;
use App\Modules\Nutrition\Reminders\MealLogNudge;
use App\Modules\Vehicles\Reminders\RoadTaxReminders;
use App\Modules\Vehicles\Reminders\ServiceDueReminders;
use App\Modules\Water\Reminders\WaterNudge;
use App\Modules\Weight\Reminders\WeighInNudge;

return [

    /*
    | Reminder sources: classes that find what is due for a user. Order is the order shown in Settings.
    */
    'sources' => [
        ServiceDueReminders::class,
        RoadTaxReminders::class,
        WeighInNudge::class,
        MealLogNudge::class,
        WaterNudge::class,
        WeeklyInsightReady::class,
    ],

    /*
    | Longest quiet-hours span a user may set, in minutes (20 hours), so reminders can never be silenced all day.
    */
    'quiet_max_minutes' => 1200,

    /*
    | Minutes after a nudge's usual time during which it may still be sent.
    */
    'nudge_window_minutes' => 120,

    /*
    | Seconds a push service keeps an undelivered message, by kind.
    */
    'ttl' => ['event' => 86400, 'nudge' => 7200, 'test' => 600],

    /*
    | Most devices one account can register.
    */
    'max_devices' => 10,

    /*
    | Rate limit for the "send a test notification" action.
    */
    'test_limit' => ['attempts' => 5, 'decay_seconds' => 600],

    /*
    | Days a reminder log row is kept.
    */
    'log_ttl_days' => 365,

    /*
    | Days a bell item is kept, and how many the list shows per page.
    */
    'inbox_ttl_days' => 90,

    'inbox_per_page' => 20,

    /*
    | Push service hosts a device endpoint may point at (Str::is patterns). Stops the server being used to POST to
    | arbitrary URLs.
    */
    'push_hosts' => [
        'fcm.googleapis.com',
        'android.googleapis.com',
        'web.push.apple.com',
        '*.push.apple.com',
        '*.push.services.mozilla.com',
        '*.notify.windows.com',
    ],

    'icon' => '/icons/icon-192.png',

    'badge' => '/icons/badge-96.png',

];
