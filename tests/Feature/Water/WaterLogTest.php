<?php

use App\Models\User;
use App\Modules\Water\Models\WaterLog;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-25 12:00:00');
});

function drinker(string $timezone = 'UTC'): User
{
    return User::factory()->create(['timezone' => $timezone]);
}

function glass(User $user, string $date = '2026-12-25'): WaterLog
{
    return WaterLog::factory()->for($user)->create(['drunk_on' => $date]);
}

it('adds a glass to today', function () {
    $user = drinker();

    $this->actingAs($user)->post(route('water.store'), ['date' => '2026-12-25', 'client_key' => (string) Str::uuid()])
        ->assertRedirect();

    $row = $user->waterLogs()->sole();
    expect($row->ml)->toBe(250)->and($row->drunk_on->toDateString())->toBe('2026-12-25');

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('water.glasses', 1)->where('water.ml', 250));
});

it('ignores a retried glass', function () {
    $user = drinker();
    $body = ['date' => '2026-12-25', 'client_key' => (string) Str::uuid()];

    $this->actingAs($user)->post(route('water.store'), $body);
    $this->actingAs($user)->post(route('water.store'), $body)->assertRedirect()->assertSessionDoesntHaveErrors();
    expect($user->waterLogs()->count())->toBe(1);

    $this->actingAs($user)->post(route('water.store'), ['date' => '2026-12-25', 'client_key' => (string) Str::uuid()]);
    expect($user->waterLogs()->count())->toBe(2);
});

it('adds a glass to a past day', function () {
    $user = drinker();

    $this->actingAs($user)->post(route('water.store'), ['date' => '2026-12-20', 'client_key' => (string) Str::uuid()])->assertRedirect();

    expect($user->waterLogs()->sole()->drunk_on->toDateString())->toBe('2026-12-20');
    $this->actingAs($user)->get(route('food.index', ['date' => '2026-12-20']))
        ->assertInertia(fn (Assert $page) => $page->where('water.date', '2026-12-20')->where('water.glasses', 1));
    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('water.glasses', 0));
});

it('refuses a future day and a day before 2000', function () {
    $user = drinker();

    foreach (['2026-12-26', '1999-12-31'] as $date) {
        $this->actingAs($user)->post(route('water.store'), ['date' => $date, 'client_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('date');
    }

    expect($user->waterLogs()->count())->toBe(0);
});

it("adds to the user's today", function () {
    $this->travelTo('2026-12-24 17:30:00');
    $body = fn () => ['date' => '2026-12-25', 'client_key' => (string) Str::uuid()];

    $this->actingAs(drinker('Asia/Kuala_Lumpur'))->post(route('water.store'), $body())->assertSessionDoesntHaveErrors();
    $this->actingAs(drinker('UTC'))->post(route('water.store'), $body())->assertSessionHasErrors('date');
});

it('caps a day at 40 glasses', function () {
    $user = drinker();
    WaterLog::factory()->for($user)->count(40)->create(['drunk_on' => '2026-12-25']);
    $stored = $user->waterLogs()->first()->client_key;

    $this->actingAs($user)->post(route('water.store'), ['date' => '2026-12-25', 'client_key' => (string) Str::uuid()])
        ->assertSessionHasErrors(['date' => 'You can log up to 40 glasses a day.']);

    $this->actingAs($user)->post(route('water.store'), ['date' => '2026-12-25', 'client_key' => $stored])
        ->assertRedirect()->assertSessionDoesntHaveErrors();

    expect($user->waterLogs()->count())->toBe(40);
});

it('undoes one glass by its key', function () {
    $user = drinker();
    [$a, $b, $c] = [glass($user), glass($user), glass($user)];

    $this->actingAs($user)->delete(route('water.destroy', $b->client_key))->assertRedirect();

    expect($user->waterLogs()->pluck('id')->all())->toEqualCanonicalizing([$a->id, $c->id]);
});

it("removes the day's newest glass", function () {
    $user = drinker();
    $older = glass($user);
    $newer = glass($user);
    $other = glass($user, '2026-12-24');

    $this->actingAs($user)->delete(route('water.destroyLast', ['date' => '2026-12-25']))->assertRedirect();

    expect($user->waterLogs()->pluck('id')->all())->toEqualCanonicalizing([$older->id, $other->id])
        ->and($user->waterLogs()->whereKey($newer->id)->exists())->toBeFalse();
});

it('does nothing when there is no glass to remove', function () {
    $user = drinker();

    $this->actingAs($user)->delete(route('water.destroy', (string) Str::uuid()))->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->actingAs($user)->delete(route('water.destroyLast', ['date' => '2026-12-25']))->assertRedirect()->assertSessionDoesntHaveErrors();
});

it("never touches another user's glass", function () {
    $owner = drinker();
    $row = glass($owner, '2026-12-24');

    $intruder = drinker();
    $this->actingAs($intruder)->delete(route('water.destroy', $row->client_key))->assertRedirect();
    $this->actingAs($intruder)->delete(route('water.destroyLast', ['date' => '2026-12-24']))->assertRedirect();

    expect($owner->waterLogs()->count())->toBe(1);
});

it('is for signed-in users only', function () {
    $this->post(route('water.store'), ['date' => '2026-12-25', 'client_key' => (string) Str::uuid()])
        ->assertRedirect(route('login'));
});
