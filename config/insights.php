<?php

return [

    /*
    | Local time (in the user's time zone) from which Monday's weekly insight is generated.
    */
    'generate_from' => '06:00',

    /*
    | Days with a meal or a weight entry a week needs before an insight is worth generating.
    */
    'min_logged_days' => 3,

    /*
    | Weeks of insights kept, and how many earlier ones the page shows.
    */
    'keep_weeks' => 52,
    'earlier_shown' => 12,

    /*
    | Seconds after which a pending insight or chat answer counts as stale and may be retried.
    */
    'insight_stale_after_s' => 600,
    'chat_stale_after_s' => 150,

    /*
    | Chat: messages and characters of history sent to the model, and messages shown on the page.
    */
    'chat_history' => 10,
    'chat_history_chars' => 8000,
    'chat_shown' => 50,

    /*
    | A service due within this many days is worth a push in the insight notification.
    */
    'push_within_days' => 3,

    /*
    | Most cars included in a summary.
    */
    'max_cars' => 5,
];
