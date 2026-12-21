<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

it('clears the Inertia history after logout', function () {
    $this->actingAs(User::factory()->create())->post(route('logout'))->assertRedirect(route('home'));

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => expect($page->toArray())->toHaveKey('clearHistory', true));
});

it('does not clear the history on an ordinary visit', function () {
    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => expect($page->toArray())->not->toHaveKey('clearHistory'));
});

it('encrypts the history only on secure requests', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('https://life3000.test/dashboard')
        ->assertInertia(fn (Assert $page) => expect($page->toArray())->toHaveKey('encryptHistory', true));

    $this->actingAs($user)->get('http://life3000.test/dashboard')
        ->assertInertia(fn (Assert $page) => expect($page->toArray())->not->toHaveKey('encryptHistory'));
});

it('encrypts the history behind a trusted proxy that forwards https', function () {
    config(['trustedproxy.proxies' => '*']);

    $this->actingAs(User::factory()->create())
        ->get('http://life3000.test/dashboard', ['X-Forwarded-Proto' => 'https'])
        ->assertInertia(fn (Assert $page) => expect($page->toArray())->toHaveKey('encryptHistory', true));
});

it('ignores forwarded headers when no proxy is trusted', function () {
    config(['trustedproxy.proxies' => null]);

    $this->actingAs(User::factory()->create())
        ->get('http://life3000.test/dashboard', ['X-Forwarded-Proto' => 'https'])
        ->assertInertia(fn (Assert $page) => expect($page->toArray())->not->toHaveKey('encryptHistory'));
});

it('reads the trusted proxies from TRUSTED_PROXIES through config', function () {
    $_ENV['TRUSTED_PROXIES'] = '10.0.0.1,10.0.0.2';
    $_SERVER['TRUSTED_PROXIES'] = '10.0.0.1,10.0.0.2';

    try {
        expect((require config_path('trustedproxy.php'))['proxies'])->toBe('10.0.0.1,10.0.0.2');
    } finally {
        unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
    }

    expect((require config_path('trustedproxy.php'))['proxies'])->toBeNull();
});
