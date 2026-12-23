<?php

use App\Models\User;
use App\Modules\Admin\Settings\AiSettings;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

it('shows every setting with its source', function () {
    actingAs($this->admin)->get('/admin/ai/settings')->assertInertia(fn (Assert $page) => $page
        ->component('admin/AiSettings')
        ->has('settings', count(AiSettings::KEYS))
        ->where('efforts', ['low', 'medium', 'high', 'xhigh']));
});

it('saves a setting after the password was confirmed', function () {
    actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put('/admin/ai/settings', ['key' => 'reasoning_effort', 'value' => 'medium'])
        ->assertRedirect();

    expect(config('llm.reasoning_effort'))->toBe('medium');

    actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete('/admin/ai/settings/reasoning_effort')
        ->assertRedirect();
});

it('asks for the password first', function () {
    actingAs($this->admin)->put('/admin/ai/settings', ['key' => 'reasoning_effort', 'value' => 'medium'])
        ->assertRedirect(route('password.confirm'));
    actingAs($this->admin)->delete('/admin/ai/settings/reasoning_effort')
        ->assertRedirect(route('password.confirm'));
});

it('refuses a value out of range', function () {
    $confirmed = ['auth.password_confirmed_at' => time()];

    actingAs($this->admin)->withSession($confirmed)
        ->put('/admin/ai/settings', ['key' => 'timeout_ms', 'value' => 200000])
        ->assertSessionHasErrors('value');

    actingAs($this->admin)->withSession($confirmed)
        ->put('/admin/ai/settings', ['key' => 'password', 'value' => 'x'])
        ->assertSessionHasErrors('key');

    actingAs($this->admin)->withSession($confirmed)
        ->delete('/admin/ai/settings/password')
        ->assertNotFound();
});

it('answers 404 to a non-admin', function () {
    $user = User::factory()->create();

    actingAs($user)->get('/admin/ai/settings')->assertNotFound();
    actingAs($user)->put('/admin/ai/settings', ['key' => 'timeout_ms', 'value' => 20000])->assertNotFound();
    actingAs($user)->delete('/admin/ai/settings/timeout_ms')->assertNotFound();
});
