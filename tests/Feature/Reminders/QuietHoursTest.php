<?php

use App\Models\User;

it('gives new users quiet hours from 22:00 to 07:00', function () {
    $user = User::factory()->create();

    expect($user->quiet_from)->toBe('22:00:00')
        ->and($user->quiet_until)->toBe('07:00:00');

    $fresh = $user->fresh();

    expect($fresh->quiet_from)->toBe('22:00:00')
        ->and($fresh->quiet_until)->toBe('07:00:00');
});
