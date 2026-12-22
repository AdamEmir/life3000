<?php

use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo('2026-12-22 04:00:00');
    fakeLlm();
});

it('shows a receipt to its owner only', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $second = carWithOil($user, '2026-12-01', 49000, null, 'Axia');
    $path = "users/{$user->id}/receipts/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $record = $vehicle->serviceRecords()->create(['serviced_on' => '2026-12-10', 'odometer_km' => 49500, 'receipt_path' => $path]);
    $bare = $vehicle->serviceRecords()->create(['serviced_on' => '2026-12-11', 'odometer_km' => 49600]);

    $response = $this->actingAs($user)->get(route('vehicles.records.receipt', [$vehicle->id, $record->id]))->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');

    $this->get(route('vehicles.records.receipt', [$vehicle->id, $bare->id]))->assertNotFound();
    $this->get(route('vehicles.records.receipt', [$second->id, $record->id]))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('vehicles.records.receipt', [$vehicle->id, $record->id]))->assertNotFound();
});

it('answers 404 when the receipt file is missing', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $record = $vehicle->serviceRecords()->create([
        'serviced_on' => '2026-12-10', 'odometer_km' => 49500, 'receipt_path' => "users/{$user->id}/receipts/gone.jpg",
    ]);

    $this->actingAs($user)->get(route('vehicles.records.receipt', [$vehicle->id, $record->id]))->assertNotFound();
});

it('deleting a record or the car deletes the receipt', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $paths = ["users/{$user->id}/receipts/a.jpg", "users/{$user->id}/receipts/b.jpg", "users/{$user->id}/receipts/c.jpg"];
    foreach ($paths as $i => $path) {
        Storage::disk('local')->put($path, 'img');
        $vehicle->serviceRecords()->create(['serviced_on' => '2026-12-1'.$i, 'odometer_km' => 49500 + $i, 'receipt_path' => $path]);
    }

    $first = $vehicle->serviceRecords()->where('receipt_path', $paths[0])->sole();
    $this->actingAs($user)->delete(route('vehicles.records.destroy', [$vehicle->id, $first->id]));
    Storage::disk('local')->assertMissing($paths[0]);
    Storage::disk('local')->assertExists($paths[1]);

    $this->delete(route('vehicles.destroy', $vehicle->id));
    Storage::disk('local')->assertMissing($paths[1]);
    Storage::disk('local')->assertMissing($paths[2]);
});
