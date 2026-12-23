<?php

use App\Support\DisplayDate;

it('formats a day as the pages do', function () {
    app()->setLocale('en');
    expect(DisplayDate::format('2026-12-01'))->toBe('Dec 1, 2026');

    app()->setLocale('ms');
    expect(DisplayDate::format('2026-12-01'))->toBe('1 Dis 2026');
});
