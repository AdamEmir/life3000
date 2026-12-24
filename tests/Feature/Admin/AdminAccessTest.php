<?php

use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;

it('answers 404 to a user, sends a guest to log in and logs a disabled admin out', function () {
    get('/admin')->assertRedirect('/login');

    actingAs(User::factory()->create())->get('/admin')->assertNotFound();
    actingAs(User::factory()->admin()->disabled()->create())->get('/admin')->assertRedirect('/login');
});

it('lets an admin in', function () {
    actingAs(User::factory()->admin()->create())->get('/admin')->assertRedirect('/admin/ai');
});

it('grants and revokes admin from the command line', function () {
    $user = User::factory()->create();

    artisan('admin:grant', ['email' => $user->email])->assertSuccessful();
    expect($user->refresh()->is_admin)->toBeTrue();

    artisan('admin:grant', ['email' => 'nobody@example.com'])->assertFailed();

    artisan('admin:revoke', ['email' => $user->email])->assertFailed();
    expect($user->refresh()->is_admin)->toBeTrue();

    User::factory()->admin()->create();
    artisan('admin:revoke', ['email' => $user->email])->assertSuccessful();
    expect($user->refresh()->is_admin)->toBeFalse();
});

it('never mass-assigns the admin flag', function () {
    $user = User::factory()->create()->fill(['is_admin' => true]);

    expect($user->is_admin)->toBeFalse();
});

it('shares isAdmin only with an active admin', function () {
    actingAs(User::factory()->create())->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.user.isAdmin', false));

    actingAs(User::factory()->admin()->create())->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.user.isAdmin', true));
});
