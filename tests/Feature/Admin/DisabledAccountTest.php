<?php

use App\Models\User;
use App\Modules\Admin\Services\AccountStatus;
use Illuminate\Support\Facades\DB;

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
