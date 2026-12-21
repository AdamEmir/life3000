<?php

use App\Models\User;

it('saves language and time zone', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('preferences.update'), ['locale' => 'ms', 'timezone' => 'Asia/Kuching'])
        ->assertRedirect(route('preferences.edit'));

    expect($user->fresh())->locale->toBe('ms')->timezone->toBe('Asia/Kuching');
});

it('rejects an unknown language or time zone', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('preferences.update'), ['locale' => 'fr', 'timezone' => 'Mars/Base'])
        ->assertSessionHasErrors(['locale', 'timezone']);
});

it('shows the preferences page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('preferences.edit'))
        ->assertOk();
});

it('serves pages in the user language', function () {
    $this->actingAs(User::factory()->create(['locale' => 'ms']))
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('locale', 'ms'));
});

it('defaults to English', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('locale', 'en'));
});

it('stores the browser time zone at sign-up', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'tz@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'timezone' => 'Asia/Kuching',
    ]);

    expect(User::first()->timezone)->toBe('Asia/Kuching');
});

it('falls back to the default time zone at sign-up when none is sent', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'tz2@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    expect(User::first()->timezone)->toBe('Asia/Kuala_Lumpur');
});

it('uses the locale cookie for guests', function () {
    $this->withUnencryptedCookie('locale', 'ms')->get(route('login'))
        ->assertInertia(fn ($page) => $page->where('locale', 'ms'));
});

it('ignores an unknown locale cookie', function () {
    $this->withUnencryptedCookie('locale', '../../etc')->get(route('login'))
        ->assertInertia(fn ($page) => $page->where('locale', 'en'));
});
