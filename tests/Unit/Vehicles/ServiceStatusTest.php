<?php

use App\Modules\Vehicles\Enums\ServiceStatus;

it('ranks overdue first and unknown last', function () {
    expect(ServiceStatus::Overdue->rank())->toBe(0)
        ->and(ServiceStatus::DueSoon->rank())->toBe(1)
        ->and(ServiceStatus::Ok->rank())->toBe(2)
        ->and(ServiceStatus::Unknown->rank())->toBe(3);
});
