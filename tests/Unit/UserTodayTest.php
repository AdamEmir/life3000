<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

it('today follows the user timezone', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 16:30:00', 'UTC')); // 00:30 on the 21st in KL

    expect(User::factory()->make(['timezone' => 'Asia/Kuala_Lumpur'])->today()->toDateString())->toBe('2026-12-21');
    expect(User::factory()->make(['timezone' => 'UTC'])->today()->toDateString())->toBe('2026-12-20');
});
