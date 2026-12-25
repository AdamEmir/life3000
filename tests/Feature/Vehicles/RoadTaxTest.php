<?php

use App\Models\User;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 02:00:00'); // 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
});

/** Insert a bell row for the user with the given subject and url. */
function roadTaxBell(User $user, string $subject, string $url): void
{
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(),
        'type' => 'road_tax',
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->id,
        'data' => json_encode(['subject' => $subject, 'title' => 'T', 'body' => 'B', 'url' => $url]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('saves the road tax date with the car', function () {
    $this->actingAs($this->user)->post(route('vehicles.store'), [
        'name' => 'Myvi', 'odometer_km' => '1000', 'road_tax_expires_on' => '2027-03-14',
    ])->assertSessionHasNoErrors();

    $car = $this->user->vehicles()->firstOrFail();
    expect($car->road_tax_expires_on->toDateString())->toBe('2027-03-14');

    $this->actingAs($this->user)->put(route('vehicles.update', $car->id), ['name' => 'Myvi', 'road_tax_expires_on' => ''])
        ->assertSessionHasNoErrors();

    expect($car->refresh()->road_tax_expires_on)->toBeNull();
});

it('renews road tax from the car page', function () {
    $car = Vehicle::factory()->for($this->user)->create(['road_tax_expires_on' => '2027-03-14']);

    $this->actingAs($this->user)->put(route('vehicles.road-tax.update', $car->id), ['road_tax_expires_on' => '2028-03-14'])
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Road tax date saved.']);

    expect($car->refresh()->road_tax_expires_on->toDateString())->toBe('2028-03-14');
});

it('refuses road tax dates out of range', function (string $date) {
    $car = Vehicle::factory()->for($this->user)->create();

    $this->actingAs($this->user)->put(route('vehicles.update', $car->id), ['name' => 'Myvi', 'road_tax_expires_on' => $date])
        ->assertSessionHasErrors('road_tax_expires_on');
    $this->actingAs($this->user)->put(route('vehicles.road-tax.update', $car->id), ['road_tax_expires_on' => $date])
        ->assertSessionHasErrors('road_tax_expires_on');

    expect($car->refresh()->road_tax_expires_on)->toBeNull();
})->with(['too old' => '2024-12-21', 'too far' => '2028-12-23', 'bad format' => '14/03/2027']);

it('accepts road tax dates at the range limits', function (string $date) {
    $car = Vehicle::factory()->for($this->user)->create();

    $this->actingAs($this->user)->put(route('vehicles.update', $car->id), ['name' => 'Myvi', 'road_tax_expires_on' => $date])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->user)->put(route('vehicles.road-tax.update', $car->id), ['road_tax_expires_on' => $date])
        ->assertSessionHasNoErrors();

    expect($car->refresh()->road_tax_expires_on->toDateString())->toBe($date);
})->with(['oldest' => '2024-12-22', 'newest' => '2028-12-22']);

it('requires a date on the renewal endpoint', function () {
    $car = Vehicle::factory()->for($this->user)->create();

    $this->actingAs($this->user)->put(route('vehicles.road-tax.update', $car->id), [])
        ->assertSessionHasErrors('road_tax_expires_on');
});

it('keeps other users\' cars out of reach', function () {
    $car = Vehicle::factory()->for(User::factory())->create(['road_tax_expires_on' => '2027-03-14']);

    $this->actingAs($this->user)->put(route('vehicles.road-tax.update', $car->id), ['road_tax_expires_on' => '2028-03-14'])
        ->assertNotFound();

    expect($car->refresh()->road_tax_expires_on->toDateString())->toBe('2027-03-14');
});

it('shows the road tax on the car page and the list', function () {
    $car = Vehicle::factory()->for($this->user)->create(['road_tax_expires_on' => '2027-01-21']);

    $this->actingAs($this->user)->get(route('vehicles.show', $car->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('vehicle.roadTax', ['expiresOn' => '2027-01-21', 'status' => 'expiring_soon', 'daysLeft' => 30]));

    $this->actingAs($this->user)->get(route('vehicles.index'))
        ->assertInertia(fn (Assert $page) => $page->where('vehicles.0.roadTax.status', 'expiring_soon'));

    $car->update(['road_tax_expires_on' => null]);

    $this->actingAs($this->user)->get(route('vehicles.show', $car->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('vehicle.roadTax', ['expiresOn' => null, 'status' => 'not_set', 'daysLeft' => null]));
});

it('uses the user\'s today for the status', function () {
    $this->travelTo('2026-12-21 16:30:00'); // already 22 Dec in Kuala Lumpur
    $this->user->update(['timezone' => 'Pacific/Honolulu']); // 21 Dec 06:30 there
    $car = Vehicle::factory()->for($this->user)->create(['road_tax_expires_on' => '2026-12-21']);

    // Honolulu: today is 21 Dec, so it expires today.
    $this->actingAs($this->user)->get(route('vehicles.show', $car->id))
        ->assertInertia(fn (Assert $page) => $page->where('vehicle.roadTax.status', 'expiring_soon')->where('vehicle.roadTax.daysLeft', 0));

    $this->user->update(['timezone' => 'Asia/Kuala_Lumpur']);

    $this->actingAs($this->user->refresh())->get(route('vehicles.show', $car->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('vehicle.roadTax.status', 'expired')->where('vehicle.roadTax.daysLeft', -1));
});

it('removes only that car\'s bell items', function () {
    $a = Vehicle::factory()->for($this->user)->create();
    $other = User::factory()->create();
    roadTaxBell($this->user, "vehicle:{$a->id}:road_tax", "/vehicles/{$a->id}");
    roadTaxBell($this->user, 'summary', "/vehicles/{$a->id}");
    roadTaxBell($this->user, "vehicle:{$a->id}0:road_tax", "/vehicles/{$a->id}0");
    roadTaxBell($this->user, 'insight:1', '/insights');
    roadTaxBell($other, "vehicle:{$a->id}:road_tax", "/vehicles/{$a->id}");

    $this->actingAs($this->user)->delete(route('vehicles.destroy', $a->id))->assertRedirect(route('vehicles.index'));

    expect($this->user->notifications()->get()->map(fn ($n) => $n->data['subject'])->sort()->values()->all())
        ->toBe(collect(['insight:1', "vehicle:{$a->id}0:road_tax"])->sort()->values()->all())
        ->and($other->notifications()->count())->toBe(1);
});

it('words road tax date errors plainly', function (string $date, string $message) {
    $car = Vehicle::factory()->for($this->user)->create();

    $this->actingAs($this->user)->put(route('vehicles.update', $car->id), ['name' => 'Myvi', 'road_tax_expires_on' => $date])
        ->assertSessionHasErrors(['road_tax_expires_on' => $message]);
    $this->actingAs($this->user)->put(route('vehicles.road-tax.update', $car->id), ['road_tax_expires_on' => $date])
        ->assertSessionHasErrors(['road_tax_expires_on' => $message]);
})->with([
    'bad format' => ['14/03/2027', 'Enter a valid date.'],
    'too old' => ['2024-12-21', 'Enter a date no more than 2 years ago.'],
    'too far' => ['2028-12-23', 'Enter a date no more than 2 years ahead.'],
]);

it('words the missing renewal date plainly', function () {
    $car = Vehicle::factory()->for($this->user)->create();

    $this->actingAs($this->user)->put(route('vehicles.road-tax.update', $car->id), [])
        ->assertSessionHasErrors(['road_tax_expires_on' => 'Enter the new expiry date.']);
});

it('words road tax date errors in Malay', function () {
    $car = Vehicle::factory()->for($this->user)->create();
    $this->user->update(['locale' => 'ms']);

    $this->actingAs($this->user)->put(route('vehicles.road-tax.update', $car->id), [])
        ->assertSessionHasErrors(['road_tax_expires_on' => 'Masukkan tarikh tamat tempoh yang baharu.']);
});

it('lets an old stored road tax date stay while the car is edited', function () {
    $car = Vehicle::factory()->for($this->user)->create(['road_tax_expires_on' => '2023-12-01']);

    $this->actingAs($this->user)->put(route('vehicles.update', $car->id), ['name' => 'Renamed', 'road_tax_expires_on' => '2023-12-01'])
        ->assertSessionHasNoErrors();
    expect($car->refresh()->name)->toBe('Renamed');

    $this->actingAs($this->user)->put(route('vehicles.update', $car->id), ['name' => 'Again', 'road_tax_expires_on' => '2023-11-30'])
        ->assertSessionHasErrors('road_tax_expires_on');
    expect($car->refresh()->name)->toBe('Renamed');
});
