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
