<?php

use App\Models\User;
use App\Modules\Reminders\Services\PushSetup;

it('never has real VAPID keys in tests', function () {
    expect(config('webpush.vapid.public_key'))->toBeEmpty()
        ->and(config('webpush.vapid.private_key'))->toBeEmpty();

    $setup = app(PushSetup::class);

    expect($setup->available())->toBeFalse()
        ->and($setup->publicKey())->toBeNull();

    fakeVapid();

    expect($setup->available())->toBeTrue()
        ->and($setup->publicKey())->toBe(config('webpush.vapid.public_key'));
});

it('deletes the devices of a deleted account', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    pushDevice($a);
    pushDevice($a);
    pushDevice($b);

    $a->delete();

    expect(DB::table('push_subscriptions')->where('subscribable_id', $a->id)->count())->toBe(0)
        ->and(DB::table('push_subscriptions')->where('subscribable_id', $b->id)->count())->toBe(1);
});
