<?php

use App\Models\User;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Jobs\RunLlmDraft;
use App\Modules\Llm\Models\LlmDraft;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-12-22 04:00:00');
});

it('shows a ready draft to its owner', function () {
    $user = User::factory()->create();
    $draft = readyDraft($user, LlmTask::MealText, ['foods' => [['name' => 'Roti canai', 'kcal' => 310]]]);

    $this->actingAs($user)->getJson(route('llm.drafts.show', $draft))
        ->assertOk()
        ->assertExactJson([
            'id' => $draft->id,
            'task' => 'meal_text',
            'status' => 'ready',
            'error' => null,
            'message' => null,
            'result' => ['foods' => [['name' => 'Roti canai', 'kcal' => 310]]],
        ])
        ->assertJsonPath('result.foods.0.name', 'Roti canai');
});

it('shows a failed draft with a message', function () {
    $user = User::factory()->create();
    $draft = LlmDraft::factory()->for($user)->create(['status' => LlmDraftStatus::Failed, 'error' => LlmFailure::Timeout]);

    $this->actingAs($user)->getJson(route('llm.drafts.show', $draft))
        ->assertOk()
        ->assertJson([
            'status' => 'failed',
            'error' => 'timeout',
            'message' => 'The estimate took too long. Try again.',
            'result' => null,
        ]);
});

it('reports a draft stuck pending as timed out', function () {
    $user = User::factory()->create();
    $stuck = LlmDraft::factory()->for($user)->create(['started_at' => now()->subSeconds(config('llm.draft_stale_after_s') + 1)]);
    $busy = LlmDraft::factory()->for($user)->create(['started_at' => now()->subSeconds(170)]); // a slow answer, past the old 150 s window

    $this->actingAs($user)->getJson(route('llm.drafts.show', $stuck))
        ->assertOk()
        ->assertJson(['status' => 'failed', 'error' => 'timeout']);
    $this->actingAs($user)->getJson(route('llm.drafts.show', $busy))
        ->assertOk()
        ->assertJson(['status' => 'pending', 'error' => null]);

    expect($stuck->fresh()?->status)->toBe(LlmDraftStatus::Failed)
        ->and($stuck->fresh()?->error)->toBe(LlmFailure::Timeout)
        ->and($busy->fresh()?->status)->toBe(LlmDraftStatus::Pending);
});

it('cancels a draft and deletes its photo', function () {
    $user = User::factory()->create();
    Storage::disk('local')->put("users/{$user->id}/meals/a.jpg", 'x');
    $draft = LlmDraft::factory()->for($user)->create(['photo_path' => "users/{$user->id}/meals/a.jpg"]);

    $this->actingAs($user)->deleteJson(route('llm.drafts.destroy', $draft))->assertNoContent();

    expect(LlmDraft::query()->find($draft->id))->toBeNull();
    Storage::disk('local')->assertMissing("users/{$user->id}/meals/a.jpg");
});

it('keeps the photo of a draft already saved', function () {
    $user = User::factory()->create();
    Storage::disk('local')->put("users/{$user->id}/meals/a.jpg", 'x');
    $draft = readyDraft($user, LlmTask::MealPhoto, ['foods' => []], "users/{$user->id}/meals/a.jpg");
    $draft->forceFill(['consumed_at' => now()])->save();

    $this->actingAs($user)->deleteJson(route('llm.drafts.destroy', $draft))->assertNoContent();

    expect(LlmDraft::query()->find($draft->id))->toBeNull();
    Storage::disk('local')->assertExists("users/{$user->id}/meals/a.jpg");
});

it('retries a failed draft', function () {
    Queue::fake();
    $user = User::factory()->create();
    $failed = LlmDraft::factory()->for($user)->create([
        'status' => LlmDraftStatus::Failed,
        'error' => LlmFailure::Unavailable,
        'started_at' => now()->subMinutes(5),
    ]);
    $ready = readyDraft($user, LlmTask::MealText, ['foods' => [['name' => 'Roti canai']]]);

    $this->actingAs($user)->postJson(route('llm.drafts.retry', $failed))
        ->assertAccepted()
        ->assertJson(['id' => $failed->id, 'status' => 'pending', 'error' => null, 'message' => null]);

    expect($failed->fresh()?->started_at?->equalTo(now()))->toBeTrue();
    Queue::assertPushed(RunLlmDraft::class, fn (RunLlmDraft $job) => $job->draftId === $failed->id);

    $this->actingAs($user)->postJson(route('llm.drafts.retry', $ready))
        ->assertAccepted()
        ->assertJson(['id' => $ready->id, 'status' => 'ready']);

    Queue::assertPushed(RunLlmDraft::class, 1);
});

it('refuses a retry over the hourly limit', function () {
    Queue::fake();
    config(['llm.limits.meal_text' => 1]);
    $user = User::factory()->create();
    RateLimiter::hit("llm:meal_text:{$user->id}", 3600);
    $failed = LlmDraft::factory()->for($user)->create(['status' => LlmDraftStatus::Failed, 'error' => LlmFailure::Error]);

    $this->actingAs($user)->postJson(route('llm.drafts.retry', $failed))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'retry' => "You've reached the limit of AI estimates for now. Try again in 60 min.",
        ]);

    expect($failed->fresh()?->status)->toBe(LlmDraftStatus::Failed);
    Queue::assertNothingPushed();
});

it('hides the draft endpoints when no AI provider is configured', function () {
    config(['llm.driver' => null]);
    $user = User::factory()->create();
    $draft = readyDraft($user, LlmTask::MealText, ['foods' => []]);

    $this->actingAs($user)->getJson(route('llm.drafts.show', $draft))->assertNotFound();
    $this->actingAs($user)->postJson(route('llm.drafts.retry', $draft))->assertNotFound();
    $this->actingAs($user)->deleteJson(route('llm.drafts.destroy', $draft))->assertNotFound();
});

it('cannot reach another user draft', function () {
    Queue::fake();
    $user = User::factory()->create();
    $owner = User::factory()->create();
    $draft = LlmDraft::factory()->for($owner)->create(['status' => LlmDraftStatus::Failed, 'error' => LlmFailure::Error]);

    $this->actingAs($user)->getJson(route('llm.drafts.show', $draft))->assertNotFound();
    $this->actingAs($user)->deleteJson(route('llm.drafts.destroy', $draft))->assertNotFound();
    $this->actingAs($user)->postJson(route('llm.drafts.retry', $draft))->assertNotFound();

    expect($draft->fresh()?->status)->toBe(LlmDraftStatus::Failed)
        ->and($draft->fresh()?->error)->toBe(LlmFailure::Error);
    Queue::assertNothingPushed();
});
