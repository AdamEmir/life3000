<?php

use App\Models\User;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Vehicles\Models\ServiceType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo('2026-12-22 04:00:00');
    fakeLlm();
});

it('reads a receipt photo for a car', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);

    $this->actingAs($user)->postJson(route('vehicles.receipts.store', $vehicle->id), [
        'photo' => UploadedFile::fake()->image('receipt.jpg', 1024, 768),
    ])->assertStatus(202)
        ->assertJsonPath('status', 'ready')
        ->assertJsonPath('result.items.0.serviceKey', 'engine_oil')
        ->assertJsonPath('result.odometerKm', 52340);

    $draft = $user->llmDrafts()->sole();
    expect($draft->context['services']['engine_oil'])->toBe('Engine oil')
        ->and($draft->context['today'])->toBe('2026-12-22')
        ->and($draft->photo_path)->toStartWith("users/{$user->id}/receipts/");
    Storage::disk('local')->assertExists($draft->photo_path);
});

it('refuses a non-image or a missing photo', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $this->actingAs($user);

    $this->postJson(route('vehicles.receipts.store', $vehicle->id), ['photo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
        ->assertUnprocessable()->assertJsonValidationErrors('photo');
    $this->postJson(route('vehicles.receipts.store', $vehicle->id), [])
        ->assertUnprocessable()->assertJsonValidationErrors('photo');

    expect($user->llmDrafts()->count())->toBe(0);
});

it('cannot scan for another user car', function () {
    $other = carWithOil(User::factory()->create(), '2026-12-01', 49000);
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('vehicles.receipts.store', $other->id), [
        'photo' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertNotFound();

    expect(receiptDraftCount())->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

function receiptDraftCount(): int
{
    return LlmDraft::query()->count();
}

it('tells the user when the limit is reached', function () {
    config(['llm.limits.service_receipt' => 1]);
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $this->actingAs($user);

    $this->postJson(route('vehicles.receipts.store', $vehicle->id), ['photo' => UploadedFile::fake()->image('r.jpg')])->assertStatus(202);
    $response = $this->postJson(route('vehicles.receipts.store', $vehicle->id), ['photo' => UploadedFile::fake()->image('r.jpg')])
        ->assertUnprocessable();

    expect($response->json('errors.photo.0'))->toContain('limit');
});

it('is not offered without a provider', function () {
    config(['llm.driver' => null]);
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $this->actingAs($user);

    $this->postJson(route('vehicles.receipts.store', $vehicle->id), ['photo' => UploadedFile::fake()->image('r.jpg')])->assertNotFound();
    $this->postJson(route('vehicles.receipts.store', $vehicle->id), [])->assertNotFound();
    $this->get(route('vehicles.show', $vehicle->id))->assertInertia(fn (Assert $page) => $page->where('aiAvailable', false));

    config(['llm.driver' => 'fake']);
    $this->get(route('vehicles.show', $vehicle->id))->assertInertia(fn (Assert $page) => $page->where('aiAvailable', true));
});

it('lists service type keys', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    ServiceType::factory()->for($user)->create(['name' => 'Detailing']);

    $this->actingAs($user)->get(route('vehicles.show', $vehicle->id))->assertInertia(fn (Assert $page) => $page
        ->where('serviceTypes', fn ($types) => collect($types)->firstWhere('name', 'Engine oil')['key'] === 'engine_oil'
            && collect($types)->firstWhere('name', 'Detailing')['key'] === null));
});
