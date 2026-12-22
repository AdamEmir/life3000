<?php

use Illuminate\Support\Facades\DB;

it('runs the database session in UTC, like the app clock', function () {
    expect(DB::selectOne('show timezone')->TimeZone)->toBe('UTC');
});
