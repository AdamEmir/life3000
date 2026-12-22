<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

it('shows the landing page to guests', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Welcome')->where('auth.user', null));
});

it('shows the landing page to signed-in users too, so they can open the app from it', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Welcome')->whereNot('auth.user', null));
});

it('shows the landing page in the language a guest picked', function () {
    // The page's language switch writes this cookie in the browser, so it must stay unencrypted.
    $this->withUnencryptedCookie('locale', 'ms')
        ->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'ms'));
});

it('ignores a language the app does not have', function () {
    $this->withUnencryptedCookie('locale', 'fr')
        ->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->where('locale', config('app.locale')));
});
