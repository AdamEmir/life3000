<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

it('names the nav item Body in both languages', function () {
    $nav = file_get_contents(resource_path('js/lib/navigation.ts'));
    $en = json_decode(file_get_contents(lang_path('en.json')), true);
    $ms = json_decode(file_get_contents(lang_path('ms.json')), true);

    expect($nav)->toContain("title: 'Body'")
        ->and($nav)->not->toContain("title: 'Weight'")
        ->and($en['Body'])->toBe('Body')
        ->and($ms['Body'])->toBe('Badan');
});

it('renders each Body tab', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('weight.index'))
        ->assertInertia(fn (Assert $page) => $page->component('weight/Index'));
    $this->actingAs($user)->get(route('weight.measurements.index'))
        ->assertInertia(fn (Assert $page) => $page->component('weight/Measurements'));
});
