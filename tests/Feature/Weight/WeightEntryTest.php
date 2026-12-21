<?php

use App\Models\User;
use App\Modules\Weight\Models\WeightEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

it('logs a weight', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('weight.store'), ['measured_on' => $user->today()->toDateString(), 'weight_kg' => 72.4])
        ->assertRedirect();

    expect($user->weightEntries()->count())->toBe(1)
        ->and($user->weightEntries()->first()->weight_kg)->toBe('72.40');
});

it('saving twice for the same day keeps one entry', function () {
    $user = User::factory()->create();
    $date = $user->today()->toDateString();

    $this->actingAs($user)->post(route('weight.store'), ['measured_on' => $date, 'weight_kg' => 72.4]);
    $this->actingAs($user)->post(route('weight.store'), ['measured_on' => $date, 'weight_kg' => 72.1]);

    expect($user->weightEntries()->count())->toBe(1)
        ->and($user->weightEntries()->first()->weight_kg)->toBe('72.10');
});

it('accepts a decimal comma', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('weight.store'), ['measured_on' => $user->today()->toDateString(), 'weight_kg' => '72,5'])
        ->assertSessionHasNoErrors();

    expect($user->weightEntries()->first()->weight_kg)->toBe('72.50');
});

it('accepts today in the user timezone', function () {
    $this->travelTo('2026-12-20 16:30:00');
    $user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);

    $this->actingAs($user)
        ->post(route('weight.store'), ['measured_on' => '2026-12-21', 'weight_kg' => 70])
        ->assertSessionHasNoErrors();

    expect($user->weightEntries()->count())->toBe(1);
});

it('rejects future dates and impossible weights', function () {
    $this->travelTo('2026-12-20 16:30:00');
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('weight.store'), ['measured_on' => '2026-12-22', 'weight_kg' => 10])
        ->assertSessionHasErrors(['measured_on', 'weight_kg']);

    $this->actingAs($user)
        ->post(route('weight.store'), ['measured_on' => '2026-12-21', 'weight_kg' => 500])
        ->assertSessionHasErrors(['weight_kg'])
        ->assertSessionDoesntHaveErrors('measured_on');

    expect($user->weightEntries()->count())->toBe(0);
});

it('cannot touch another user entry', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $entry = WeightEntry::factory()->for($owner)->create(['weight_kg' => 80]);

    $this->actingAs($other)
        ->put(route('weight.update', $entry->id), ['measured_on' => $entry->measured_on->toDateString(), 'weight_kg' => 60])
        ->assertNotFound();
    $this->actingAs($other)->delete(route('weight.destroy', $entry->id))->assertNotFound();

    expect($entry->fresh()->weight_kg)->toBe('80.00');
});

it('updates and deletes own entry', function () {
    $user = User::factory()->create();
    $entry = WeightEntry::factory()->for($user)->create(['measured_on' => $user->today()->toDateString(), 'weight_kg' => 80]);

    $this->actingAs($user)
        ->put(route('weight.update', $entry->id), ['measured_on' => $entry->measured_on->toDateString(), 'weight_kg' => 79.5])
        ->assertRedirect();
    expect($entry->fresh()->weight_kg)->toBe('79.50');

    $this->actingAs($user)->delete(route('weight.destroy', $entry->id))->assertRedirect();
    expect($user->weightEntries()->count())->toBe(0);
});

it('refuses to move an entry onto a day that already has one', function () {
    $user = User::factory()->create();
    $a = WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-01', 'weight_kg' => 80]);
    $b = WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-02', 'weight_kg' => 79]);

    $this->actingAs($user)
        ->put(route('weight.update', $b->id), ['measured_on' => '2026-12-01', 'weight_kg' => 70])
        ->assertSessionHasErrors('measured_on');

    expect($a->fresh()->measured_on->toDateString())->toBe('2026-12-01')
        ->and($a->fresh()->weight_kg)->toBe('80.00')
        ->and($b->fresh()->measured_on->toDateString())->toBe('2026-12-02')
        ->and($b->fresh()->weight_kg)->toBe('79.00');
});

it('shows the chart series for the chosen range', function () {
    $this->travelTo('2026-12-21 08:00:00');
    $user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    foreach (range(0, 111) as $i) {
        WeightEntry::factory()->for($user)->create([
            'measured_on' => CarbonImmutable::parse('2026-12-21')->subDays($i)->toDateString(),
        ]);
    }

    $this->actingAs($user)->get(route('weight.index', ['range' => '1m']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('weight/Index')
            ->where('range', '1m')
            ->where('today', '2026-12-21')
            ->has('entries.data', 30)
            ->where('entries.data.0.measuredOn', '2026-12-21')
            ->has('series', fn (Assert $series) => $series->etc())
            ->where('series', fn ($series) => collect($series)->count() === 31
                && collect($series)->every(fn ($p) => $p['date'] >= '2026-11-21')
                && collect($series)->contains(fn ($p) => $p['date'] === '2026-11-21'))
            ->has('latest.weightKg')
            ->has('change'));
});

it('sends entries as camelCase DTO rows with numeric weights and keeps the paginator envelope', function () {
    $user = User::factory()->create();
    $entry = WeightEntry::factory()->for($user)->create([
        'measured_on' => '2026-12-20', 'weight_kg' => 72.4, 'body_fat_pct' => 18.5, 'note' => 'after run',
    ]);

    $this->actingAs($user)->get(route('weight.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('entries.data.0', [
                'id' => $entry->id,
                'measuredOn' => '2026-12-20',
                'weightKg' => 72.4,
                'bodyFatPct' => 18.5,
                'note' => 'after run',
            ])
            ->where('entries.current_page', 1)
            ->has('entries.next_page_url')
            ->where('latest', ['date' => '2026-12-20', 'weightKg' => 72.4]));
});

it('shows an empty page with no entries', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('weight.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('weight/Index')
            ->where('series', [])
            ->where('latest', null)
            ->where('change', null));
});

it('averages the first point of a range over the 6 days before it', function () {
    $this->travelTo('2026-12-21 08:00:00');
    $user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    foreach (['2026-11-14' => 100, '2026-11-15' => 90, '2026-11-21' => 80] as $date => $kg) {
        WeightEntry::factory()->for($user)->create(['measured_on' => $date, 'weight_kg' => $kg]);
    }

    $this->actingAs($user)->get(route('weight.index', ['range' => '1m']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('series.0.date', '2026-11-21')
            ->where('series.0.average7d', 85)
            ->has('series', 1));
});

it('shows Malay attribute names and messages to a Malay user', function () {
    $user = User::factory()->create(['locale' => 'ms']);

    $this->actingAs($user)->post(route('weight.store'), ['measured_on' => $user->today()->toDateString(), 'weight_kg' => 5])
        ->assertSessionHasErrors(['weight_kg' => 'Ruangan berat badan mestilah antara 20 dan 400.']);

    $this->actingAs($user)->post(route('weight.store'), ['measured_on' => $user->today()->addDay()->toDateString(), 'weight_kg' => 70])
        ->assertSessionHasErrors(['measured_on' => 'Tarikh tidak boleh pada masa hadapan.']);
});

it('shows a clear English message for a future date and a day collision', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $a = WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-01']);
    $b = WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-02']);

    $this->actingAs($user)->post(route('weight.store'), ['measured_on' => $user->today()->addDay()->toDateString(), 'weight_kg' => 70])
        ->assertSessionHasErrors(['measured_on' => "The date can't be in the future."]);

    $this->actingAs($user)->put(route('weight.update', $b->id), ['measured_on' => '2026-12-01', 'weight_kg' => 70])
        ->assertSessionHasErrors(['measured_on' => 'You already have a weight for that day.']);
});

it('shows the Malay message when an edit collides with another day', function () {
    $user = User::factory()->create(['locale' => 'ms']);
    WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-01']);
    $b = WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-02']);

    $this->actingAs($user)->put(route('weight.update', $b->id), ['measured_on' => '2026-12-01', 'weight_kg' => 70])
        ->assertSessionHasErrors(['measured_on' => 'Anda sudah ada rekod berat untuk hari itu.']);
});

it('keeps module routes behind web, auth and verified', function () {
    foreach (['weight.index', 'weight.store', 'profile.body.edit', 'profile.body.update'] as $name) {
        expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('web', 'auth', 'verified');
    }

    $this->get(route('weight.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create())->get(route('weight.index'))->assertRedirect(route('verification.notice'));
});
