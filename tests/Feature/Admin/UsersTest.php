<?php

use App\Models\User;
use App\Modules\Llm\Models\LlmRequest;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Nutrition\Models\MealItem;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Boss']);
    $this->confirmed = ['auth.password_confirmed_at' => time()];
});

it('lists users newest first with their counts', function () {
    $this->travelTo(now()->startOfDay()->addHours(12));

    $old = User::factory()->create(['name' => 'Old', 'created_at' => now()->subDays(5)]);
    $new = User::factory()->create(['name' => 'New', 'created_at' => now()->subDay()]);
    Meal::factory()->count(2)->create(['user_id' => $new->id]);

    foreach ([1, 2, 3] as $days) {
        LlmRequest::factory()->create(['user_id' => $new->id])->forceFill(['created_at' => now()->subDays($days)])->save();
    }
    LlmRequest::factory()->create(['user_id' => $new->id])->forceFill(['created_at' => now()->subDays(31)])->save();

    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/users')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/Users')
        ->where('users.data.0.name', 'Boss')
        ->where('users.data.1.name', 'New')
        ->where('users.data.2.name', 'Old')
        ->where('users.data.1.meals', 2)
        ->where('users.data.1.aiCalls30d', 3)
        ->where('users.data.1.isAdmin', false)
        ->where('users.data.0.isAdmin', true)
        ->where('users.data.2.meals', 0));
});

it('does not run a query per user', function () {
    User::factory()->count(10)->create();

    DB::enableQueryLog();
    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/users')->assertOk();
    $users = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'meals') || str_contains($q['query'], 'llm_requests'));
    DB::disableQueryLog();

    expect($users)->toHaveCount(1);
});

it('searches literally', function () {
    User::factory()->create(['name' => '50% Ali', 'email' => 'ali@example.test']);
    User::factory()->create(['name' => 'Abu', 'email' => 'abu@example.test']);

    $names = fn (string $search) => actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/users?search='.urlencode($search))
        ->viewData('page')['props']['users']['data'];

    expect(collect($names('50%'))->pluck('name')->all())->toBe(['50% Ali'])
        ->and($names('_'))->toBe([])
        ->and(collect($names('ABU@'))->pluck('name')->all())->toBe(['Abu'])
        ->and($names('\\'))->toBe([]);
});

it('pages 25 at a time', function () {
    User::factory()->count(30)->create();

    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/users')->assertInertia(fn (Assert $page) => $page
        ->has('users.data', 25)
        ->where('users.total', 31));

    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/users?page=2')->assertInertia(fn (Assert $page) => $page
        ->has('users.data', 6));
});

it('disables and enables a user after the password was confirmed', function () {
    $user = User::factory()->create();

    actingAs($this->admin)->withSession($this->confirmed)->post("/admin/users/{$user->id}/disable")->assertRedirect();
    expect($user->fresh()->disabled_at)->not->toBeNull();

    actingAs($this->admin)->withSession($this->confirmed)->post("/admin/users/{$user->id}/enable")->assertRedirect();
    expect($user->fresh()->disabled_at)->toBeNull();
});

it('asks for the password first', function () {
    $user = User::factory()->create();

    actingAs($this->admin)->post("/admin/users/{$user->id}/disable")->assertRedirect(route('password.confirm'));
    expect($user->fresh()->disabled_at)->toBeNull();
});

it('refuses to disable yourself or another admin', function () {
    $other = User::factory()->admin()->create();

    foreach ([$this->admin, $other] as $target) {
        actingAs($this->admin)->withSession($this->confirmed)->from('/admin/users')
            ->post("/admin/users/{$target->id}/disable")
            ->assertRedirect('/admin/users')
            ->assertSessionHasErrors('user');

        expect($target->fresh()->disabled_at)->toBeNull();
    }

    actingAs($this->admin)->withSession($this->confirmed)->postJson("/admin/users/{$other->id}/disable")
        ->assertStatus(422)->assertJsonValidationErrors('user');
});

it('never shows a user content', function () {
    $meal = Meal::factory()->create();
    MealItem::factory()->create(['meal_id' => $meal->id, 'name' => 'SECRET-FOOD']);

    $json = actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/users')->assertOk()->viewData('page');

    expect(json_encode($json['props']))->not->toContain('SECRET-FOOD')
        ->and(json_encode($json['props']))->not->toContain('password');
});

it('answers 404 to a non-admin', function () {
    $user = User::factory()->create();
    $target = User::factory()->create();

    actingAs($user)->withSession($this->confirmed)->get('/admin/users')->assertNotFound();
    actingAs($user)->withSession($this->confirmed)->post("/admin/users/{$target->id}/disable")->assertNotFound();
    actingAs($user)->withSession($this->confirmed)->post("/admin/users/{$target->id}/enable")->assertNotFound();
    expect($target->fresh()->disabled_at)->toBeNull();
});

it('logs who disabled or enabled which account, without the email or name', function () {
    $user = User::factory()->create(['name' => 'Target Name', 'email' => 'target@example.test']);
    Log::shouldReceive('info')->once()->with('Admin disabled an account', ['by' => $this->admin->id, 'user' => $user->id]);
    Log::shouldReceive('info')->once()->with('Admin enabled an account', ['by' => $this->admin->id, 'user' => $user->id]);

    actingAs($this->admin)->withSession($this->confirmed)->post("/admin/users/{$user->id}/disable");
    actingAs($this->admin)->withSession($this->confirmed)->post("/admin/users/{$user->id}/enable");
});
