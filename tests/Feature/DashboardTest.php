<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertOk();
});

it('shows the Today page', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));

    // The page title and breadcrumb are the translation key "Today".
    $source = file_get_contents(resource_path('js/pages/Dashboard.vue'));
    expect($source)->toContain("\$t('Today')");
});
