<?php

use App\Models\User;
use App\Modules\Admin\Models\AppSetting;
use App\Modules\Admin\Settings\AiSettings;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

it('shows every setting with its source', function () {
    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/ai/settings')->assertInertia(fn (Assert $page) => $page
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

    actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/ai/settings')->assertNotFound();
    actingAs($user)->put('/admin/ai/settings', ['key' => 'timeout_ms', 'value' => 20000])->assertNotFound();
    actingAs($user)->delete('/admin/ai/settings/timeout_ms')->assertNotFound();
});

/**
 * The setting of a key as the page props give it.
 */
function pageSetting(User $admin, string $key): array
{
    $page = actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/ai/settings')->viewData('page')['props']['settings'];

    return collect(json_decode(json_encode($page), true))->firstWhere('key', $key);
}

it('shows a saved value as set here and the .env value again after clearing', function () {
    $confirmed = ['auth.password_confirmed_at' => time()];
    $before = pageSetting($this->admin, 'limits.chat');
    expect($before['source'])->toBe('env');

    actingAs($this->admin)->withSession($confirmed)
        ->put('/admin/ai/settings', ['key' => 'limits.chat', 'value' => 5])->assertRedirect();

    $saved = pageSetting($this->admin, 'limits.chat');
    expect($saved['source'])->toBe('here')
        ->and($saved['value'])->toBe(5)
        ->and($saved['envValue'])->toBe($before['envValue']);

    actingAs($this->admin)->withSession($confirmed)
        ->delete('/admin/ai/settings/limits.chat')->assertRedirect();

    $cleared = pageSetting($this->admin, 'limits.chat');
    expect($cleared['source'])->toBe('env')
        ->and($cleared['value'])->toBe($before['envValue'])
        ->and(config('llm.limits.chat'))->toBe($before['envValue'])
        ->and(AppSetting::query()->whereKey('limits.chat')->exists())->toBeFalse();
});

it('saves a timeout through the page', function () {
    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
        ->put('/admin/ai/settings', ['key' => 'timeout_ms', 'value' => 45000])->assertRedirect();

    expect(config('llm.timeout_ms'))->toBe(45000);
});

it('refuses turning AI on when .env has no driver', function () {
    config(['llm.driver' => null]);
    app()->forgetInstance(AiSettings::class);

    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
        ->put('/admin/ai/settings', ['key' => 'enabled', 'value' => true])
        ->assertSessionHasErrors('value');

    expect(AppSetting::query()->whereKey('enabled')->exists())->toBeFalse();
});

it('sends an admin without a recent password confirmation to confirm it on every page with write actions', function (string $url) {
    $admin = User::factory()->admin()->create();

    actingAs($admin)->get($url)->assertRedirect(route('password.confirm'));
    actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->get($url)->assertOk();
})->with(['/admin/ai/settings', '/admin/users', '/admin/health']);

it('does not ask for a password on the AI usage page', function () {
    actingAs(User::factory()->admin()->create())->get('/admin/ai')->assertOk();
});
