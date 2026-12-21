<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;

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

it('keeps the guest language at sign-up', function () {
    $this->withUnencryptedCookie('locale', 'ms')->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'ms@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    expect(User::first()->locale)->toBe('ms');
});

it('shows validation errors in Malay', function () {
    $this->actingAs(User::factory()->create(['locale' => 'ms']))
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), ['name' => '', 'email' => 'bukan-emel'])
        ->assertSessionHasErrors([
            'name' => 'Ruangan nama diperlukan.',
            'email' => 'Ruangan e-mel mestilah alamat e-mel yang sah.',
        ]);
});

it('sends the verification email in Malay', function () {
    $user = User::factory()->unverified()->create(['locale' => 'ms']);
    app()->setLocale('ms');

    $mail = (new VerifyEmail)->toMail($user);

    expect($mail->subject)->toBe('Sahkan alamat e-mel anda')
        ->and($mail->actionText)->toBe('Sahkan Alamat E-mel');
});

it('accepts a legacy time zone name at sign-up and stores the current IANA name', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'legacy@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'timezone' => 'Asia/Calcutta',
    ])->assertSessionHasNoErrors();

    expect(User::first()->timezone)->toBe('Asia/Kolkata');
});

it('does not block sign-up on an unknown time zone and uses the default', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'mars@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'timezone' => 'Mars/Base',
    ])->assertSessionHasNoErrors();

    $this->assertAuthenticated();
    expect(User::first()->timezone)->toBe('Asia/Kuala_Lumpur');
});

it('accepts a legacy time zone name in preferences and stores the current IANA name', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('preferences.update'), ['locale' => 'en', 'timezone' => 'Asia/Calcutta'])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->timezone)->toBe('Asia/Kolkata');
});

it('rejects an unknown time zone in preferences', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('preferences.update'), ['locale' => 'en', 'timezone' => 'Mars/Base'])
        ->assertSessionHasErrors('timezone');
});
