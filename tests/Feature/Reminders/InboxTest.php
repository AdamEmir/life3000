<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Insert a bell row straight into the notifications table with a given creation time.
 */
function bellRow(User $user, string $title = 'Title', string|CarbonImmutable|null $at = null, bool $read = false, string $url = '/vehicles/1'): string
{
    $id = (string) Str::uuid();
    $created = $at instanceof CarbonImmutable ? $at : CarbonImmutable::parse($at ?? now());

    DB::table('notifications')->insert([
        'id' => $id,
        'type' => 'service_due',
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->id,
        'data' => json_encode(['subject' => 'vehicle:1:oil', 'title' => $title, 'body' => 'Body', 'url' => $url]),
        'read_at' => $read ? $created : null,
        'created_at' => $created,
        'updated_at' => $created,
    ]);

    return $id;
}

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 02:00:00');
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    $this->other = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
});

it('shares the unread count', function () {
    foreach (range(1, 3) as $i) {
        bellRow($this->user, "Unread $i");
    }
    bellRow($this->user, 'Read', read: true);
    bellRow($this->other);
    bellRow($this->other);

    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('inbox.unread', 3));
});

it('lists the user\'s notifications newest first, 20 a page', function () {
    foreach (range(1, 25) as $i) {
        bellRow($this->user, "Item $i", now()->subMinutes(30 - $i)->toImmutable());
    }

    $this->actingAs($this->user)->get(route('inbox.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('inbox/Index')
            ->has('items.data', 20)
            ->where('items.last_page', 2)
            ->where('items.data.0.title', 'Item 25'));

    $this->actingAs($this->user)->get(route('inbox.index', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->has('items.data', 5));
});

it('marks everything read after showing it', function () {
    bellRow($this->user, 'A');
    bellRow($this->user, 'B');

    $this->actingAs($this->user)->get(route('inbox.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data.0.unread', true)
            ->where('inbox.unread', 0));

    expect($this->user->unreadNotifications()->count())->toBe(0);

    $this->actingAs($this->user)->get(route('inbox.index'))
        ->assertInertia(fn (Assert $page) => $page->where('items.data.0.unread', false));
});

it('groups by the user\'s day', function () {
    bellRow($this->user, 'Just after midnight', CarbonImmutable::parse('2026-12-21 16:30:00'));
    bellRow($this->user, 'Just before midnight', CarbonImmutable::parse('2026-12-21 15:59:00'));

    $this->actingAs($this->user)->get(route('inbox.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data.0.today', true)
            ->where('items.data.0.localDate', '2026-12-22')
            ->where('items.data.0.localTime', '00:30')
            ->where('items.data.1.today', false)
            ->where('items.data.1.localDate', '2026-12-21'));
});

it('never shows another user\'s notifications', function () {
    bellRow($this->user, 'Mine');
    bellRow($this->other, 'Theirs');

    $this->actingAs($this->user)->get(route('inbox.index'))
        ->assertOk()
        ->assertDontSee('Theirs')
        ->assertInertia(fn (Assert $page) => $page->has('items.data', 1));

    $this->actingAs($this->other)->get(route('inbox.index'))->assertOk();

    expect($this->user->unreadNotifications()->count())->toBe(0)
        ->and($this->other->unreadNotifications()->count())->toBe(0);

    $third = User::factory()->create();
    bellRow($this->user, 'Fresh');
    $this->actingAs($third)->get(route('inbox.index'))->assertOk();
    expect($this->user->unreadNotifications()->count())->toBe(1);
});

it('tells users without a device how to turn on push', function () {
    fakeVapid();

    $this->actingAs($this->user)->get(route('inbox.index'))
        ->assertInertia(fn (Assert $page) => $page->where('hasDevices', false));

    pushDevice($this->user);

    $this->actingAs($this->user)->get(route('inbox.index'))
        ->assertInertia(fn (Assert $page) => $page->where('hasDevices', true));
});

it('shows an empty list', function () {
    $this->actingAs($this->user)->get(route('inbox.index'))
        ->assertInertia(fn (Assert $page) => $page->where('items.data', []));
});

it('passes only same-site links to the page', function () {
    bellRow($this->user, 'Good', url: '/vehicles/1');
    bellRow($this->user, 'Absolute', url: 'https://evil.example');
    bellRow($this->user, 'Protocol relative', url: '//evil.example');
    bellRow($this->user, 'Backslash', url: '/\\evil.example');
    bellRow($this->user, 'Tab', url: "/\t/evil.example");
    bellRow($this->user, 'Newline', url: "/\n/evil.example");
    bellRow($this->user, 'Space', url: ' /x');

    $this->actingAs($this->user)->get(route('inbox.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data', fn ($items) => collect($items)->pluck('url', 'title')->sortKeys()->all() === [
                'Absolute' => null,
                'Backslash' => null,
                'Good' => '/vehicles/1',
                'Newline' => null,
                'Protocol relative' => null,
                'Space' => null,
                'Tab' => null,
            ]));
});

it('refuses guests', function () {
    $this->get(route('inbox.index'))->assertRedirect(route('login'));
});

it('leaves a row created after the page was read unread', function () {
    $this->actingAs($this->user);
    $old = bellRow($this->user, 'Old');
    $later = bellRow($this->user, 'Later', now()->addSecond()->toImmutable());

    $this->get(route('inbox.index'))->assertOk();

    expect(DB::table('notifications')->where('id', $old)->value('read_at'))->not->toBeNull()
        ->and(DB::table('notifications')->where('id', $later)->value('read_at'))->toBeNull();
});
