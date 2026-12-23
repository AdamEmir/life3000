<?php

use App\Models\User;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Services\LlmDrafts;
use App\Modules\Vehicles\Data\ServiceItemInput;
use App\Modules\Vehicles\Data\ServiceRecordInput;
use App\Modules\Vehicles\Enums\ServiceRecordSource;
use App\Modules\Vehicles\Services\ServiceRecordWriter;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo('2026-12-22 04:00:00');
    fakeLlm();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function receiptPayload(array $overrides = []): array
{
    return [
        'serviced_on' => '2026-12-22',
        'odometer_km' => '52340',
        'items' => [['service_type_id' => catalogueType('engine_oil')->id]],
        ...$overrides,
    ];
}

it('saves a reviewed receipt with its photo', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $path = "users/{$user->id}/receipts/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $draft = readyDraft($user, LlmTask::ServiceReceipt, [], $path);

    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), receiptPayload(['draft_id' => $draft->id]))
        ->assertSessionHasNoErrors();

    $record = $vehicle->serviceRecords()->sole();
    expect($record->source)->toBe(ServiceRecordSource::ReceiptAi)
        ->and($record->receipt_path)->toBe($path)
        ->and($draft->refresh()->consumed_at)->not->toBeNull();

    $this->get(route('vehicles.show', $vehicle->id))->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.source', 'receipt_ai')
        ->where('records.data.0.hasReceipt', true));
});

it('editing keeps the source and the receipt', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $path = "users/{$user->id}/receipts/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $draft = readyDraft($user, LlmTask::ServiceReceipt, [], $path);
    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), receiptPayload(['draft_id' => $draft->id]));
    $record = $vehicle->serviceRecords()->sole();

    $this->put(route('vehicles.records.update', [$vehicle->id, $record->id]), receiptPayload(['workshop' => 'Ali']))
        ->assertSessionHasNoErrors();
    expect($record->refresh()->source)->toBe(ServiceRecordSource::ReceiptAi)
        ->and($record->receipt_path)->toBe($path)
        ->and($record->workshop)->toBe('Ali');

    $other = readyDraft($user, LlmTask::ServiceReceipt, []);
    $this->put(route('vehicles.records.update', [$vehicle->id, $record->id]), receiptPayload(['draft_id' => $other->id]))
        ->assertSessionHasErrors('draft_id');
});

it('refuses another user draft or a meal draft', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $foreign = readyDraft(User::factory()->create(), LlmTask::ServiceReceipt, []);
    $meal = readyDraft($user, LlmTask::MealText, []);

    foreach ([$foreign, $meal] as $draft) {
        $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), receiptPayload(['draft_id' => $draft->id]))
            ->assertSessionHasErrors('draft_id');
    }

    expect($vehicle->serviceRecords()->count())->toBe(0);
});

it('lets only one save take a draft photo', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $path = "users/{$user->id}/receipts/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $draft = readyDraft($user, LlmTask::ServiceReceipt, [], $path);
    $input = fn (string $day) => new ServiceRecordInput(
        $day, 52340, null, null, null, [new ServiceItemInput(catalogueType('engine_oil')->id, null, null)],
        ServiceRecordSource::ReceiptAi, $path, $draft->id,
    );

    $first = app(ServiceRecordWriter::class)->save($vehicle, null, $input('2026-12-20'));
    $second = app(ServiceRecordWriter::class)->save($vehicle, null, $input('2026-12-21'));

    expect($first->receipt_path)->toBe($path)
        ->and($second->receipt_path)->toBeNull()
        ->and($second->source)->toBe(ServiceRecordSource::ReceiptAi)
        ->and($draft->refresh()->consumed_at)->not->toBeNull();
});

it('keeps the photo of a saved record through prune and cancel', function () {
    $user = User::factory()->create();
    $vehicle = carWithOil($user, '2026-12-01', 49000);
    $path = "users/{$user->id}/receipts/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $draft = readyDraft($user, LlmTask::ServiceReceipt, [], $path);
    $this->actingAs($user)->post(route('vehicles.records.store', $vehicle->id), receiptPayload(['draft_id' => $draft->id]))
        ->assertSessionHasNoErrors();
    $record = $vehicle->serviceRecords()->sole();

    $draft->forceFill(['created_at' => now()->subHours(25)])->save();
    $this->artisan('model:prune', ['--model' => [LlmDraft::class]])->assertSuccessful();
    Storage::disk('local')->assertExists($path);

    $again = readyDraft($user, LlmTask::ServiceReceipt, [], $path);
    $again->forceFill(['consumed_at' => now()])->save();
    app(LlmDrafts::class)->cancel($again);
    Storage::disk('local')->assertExists($path);
    $this->get(route('vehicles.records.receipt', [$vehicle->id, $record->id]))->assertOk();
});
