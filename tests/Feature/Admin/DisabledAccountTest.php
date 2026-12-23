<?php

use App\Models\User;
use App\Modules\Admin\Services\AccountStatus;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

it('refuses the login of a disabled account', function () {
    $user = User::factory()->disabled()->create();

    post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

    assertGuest();
});

it('still refuses a wrong password the usual way', function () {
    $user = User::factory()->create();

    post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');

    assertGuest();
});

it('logs a disabled user out on the next request', function () {
    $admin = User::factory()->admin()->create();
    actingAs($admin);
    $admin->forceFill(['disabled_at' => now()])->save();

    get('/dashboard')->assertRedirect('/login')->assertSessionHas('status', 'This account is disabled.');
    assertGuest();

    get('/admin')->assertRedirect('/login');
    get('/login')->assertOk()->assertInertia(fn ($page) => $page->component('auth/Login'));
});

it('ends every session and remembered login when disabled', function () {
    $user = User::factory()->create(['remember_token' => 'remember-me']);

    foreach (['a', 'b'] as $id) {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);
    }

    app(AccountStatus::class)->disable($user);

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and($user->refresh()->remember_token)->toBeNull()
        ->and($user->disabled_at)->not->toBeNull();
});

it('lets an enabled account log in again', function () {
    $user = User::factory()->disabled()->create();

    app(AccountStatus::class)->enable($user);

    post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();

    expect($user->refresh()->disabled_at)->toBeNull();
    $this->assertAuthenticatedAs($user);
});

it('records when a user was last seen, at most every 5 minutes', function () {
    $user = User::factory()->create(['last_seen_at' => null]);
    $updatedAt = $user->refresh()->updated_at;
    actingAs($user);

    $this->travelTo('2026-12-24 10:00');
    get('/dashboard');
    expect($user->refresh()->last_seen_at->format('H:i'))->toBe('10:00');

    $this->travelTo('2026-12-24 10:03');
    get('/dashboard');
    expect($user->refresh()->last_seen_at->format('H:i'))->toBe('10:00');

    $this->travelTo('2026-12-24 10:06');
    get('/dashboard');
    expect($user->refresh()->last_seen_at->format('H:i'))->toBe('10:06')
        ->and($user->updated_at->toDateTimeString())->toBe($updatedAt->toDateTimeString());
});

it('refuses a disabled user at the two-factor challenge', function () {
    $user = User::factory()->withTwoFactor()->create();

    post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $user->forceFill(['disabled_at' => now()])->save();

    post('/two-factor-challenge', ['recovery_code' => 'recovery-code-1'])->assertSessionHasErrors('email');

    assertGuest();
});

it('refuses a disabled user whatever way they are logged in, such as a passkey', function () {
    // The passkey ceremony cannot be driven in a test, so fire the login the way every flow does.
    Route::middleware('web')->post('/_test-login/{user}', function (User $user) {
        Auth::login($user);

        return 'in';
    });
    $user = User::factory()->disabled()->create();

    post("/_test-login/{$user->id}")->assertSessionHasErrors('email');

    assertGuest();
});

it('changes the password of a disabled user but does not log them in', function () {
    Notification::fake();
    $user = User::factory()->disabled()->create();

    post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertSessionHasNoErrors();

        return true;
    });

    expect(Hash::check('new-password-123', $user->refresh()->password))->toBeTrue();
    assertGuest();
});

it('does not authenticate a disabled user by their remember-me cookie', function () {
    $user = User::factory()->create();
    $cookie = collect(
        post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])->headers->getCookies(),
    )->first(fn ($c) => str_starts_with($c->getName(), 'remember_web'));
    expect($cookie)->not->toBeNull();

    Auth::logout();
    $user->forceFill(['disabled_at' => now()])->save();

    $this->flushSession();
    $this->withCookie($cookie->getName(), $cookie->getValue())->get('/dashboard')->assertRedirect('/login');

    assertGuest();
});

it('rehashes an outdated password hash on login', function () {
    $user = User::factory()->create();
    $old = $user->password;
    Hash::setRounds(6);

    post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();

    expect($user->refresh()->password)->not->toBe($old)
        ->and(Hash::check('password', $user->password))->toBeTrue()
        ->and(Hash::needsRehash($user->password))->toBeFalse();
});
