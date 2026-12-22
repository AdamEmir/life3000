<?php

use App\Models\User;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use App\Modules\Llm\Jobs\RunLlmDraft;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Services\LlmDrafts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-12-22 04:00:00');
});

it('starts a draft and runs it', function () {
    fakeLlm();
    $user = User::factory()->create();

    $draft = app(LlmDrafts::class)->start($user, LlmTask::MealText, '2 roti canai', null);

    expect($draft->status)->toBe(LlmDraftStatus::Ready)
        ->and($draft->result['foods'])->toHaveCount(2)
        ->and($draft->result['foods'][0]['name'])->toBe('Roti canai')
        ->and($user->llmRequests()->count())->toBe(1);
});

it('keeps the draft pending until the worker runs', function () {
    Queue::fake();
    $user = User::factory()->create();

    $draft = app(LlmDrafts::class)->start($user, LlmTask::MealText, '2 roti canai', null);

    expect($draft->status)->toBe(LlmDraftStatus::Pending)
        ->and($draft->input_text)->toBe('2 roti canai')
        ->and($draft->started_at->equalTo(now()))->toBeTrue();
    Queue::assertPushed(RunLlmDraft::class, fn (RunLlmDraft $job) => $job->draftId === $draft->id);
});

it('stores the photo of a photo estimate', function () {
    Queue::fake();
    $user = User::factory()->create();

    $draft = app(LlmDrafts::class)->start($user, LlmTask::MealPhoto, null, UploadedFile::fake()->image('meal.jpg'));

    expect($draft->photo_path)->toStartWith("users/{$user->id}/meals/");
    Storage::disk('local')->assertExists((string) $draft->photo_path);
});

it('starting again cancels the pending draft', function () {
    Queue::fake();
    $user = User::factory()->create();
    $drafts = app(LlmDrafts::class);

    $first = $drafts->start($user, LlmTask::MealPhoto, null, UploadedFile::fake()->image('a.jpg'));
    $second = $drafts->start($user, LlmTask::MealPhoto, null, UploadedFile::fake()->image('b.jpg'));

    expect(LlmDraft::query()->find($first->id))->toBeNull()
        ->and($second->fresh()?->status)->toBe(LlmDraftStatus::Pending);
    Storage::disk('local')->assertMissing((string) $first->photo_path);
    Storage::disk('local')->assertExists((string) $second->photo_path);
});

it('stops at the hourly limit', function () {
    Queue::fake();
    config(['llm.limits.meal_photo' => 2]);
    $user = User::factory()->create();
    $drafts = app(LlmDrafts::class);

    $drafts->start($user, LlmTask::MealPhoto, null, UploadedFile::fake()->image('a.jpg'));
    $drafts->start($user, LlmTask::MealPhoto, null, UploadedFile::fake()->image('b.jpg'));

    try {
        $drafts->start($user, LlmTask::MealPhoto, null, UploadedFile::fake()->image('c.jpg'));
        $this->fail('The third start was allowed.');
    } catch (LlmRateLimited $e) {
        expect($e->availableIn)->toBeGreaterThan(0)
            ->and($e->minutes())->toBeGreaterThanOrEqual(1);
    }

    // The cancelled first draft took its photo; only the second is on disk, and no third was stored.
    expect(Storage::disk('local')->files("users/{$user->id}/meals"))->toHaveCount(1)
        ->and($user->llmDrafts()->count())->toBe(1);

    $other = User::factory()->create();
    expect($drafts->start($other, LlmTask::MealPhoto, null, UploadedFile::fake()->image('d.jpg'))->status)
        ->toBe(LlmDraftStatus::Pending);

    $this->travel(61)->minutes();

    expect($drafts->start($user, LlmTask::MealPhoto, null, UploadedFile::fake()->image('e.jpg'))->status)
        ->toBe(LlmDraftStatus::Pending);
});

it('records a failure on the draft', function () {
    fakeLlm()->failWith(LlmFailure::Unavailable);
    $user = User::factory()->create();

    $draft = app(LlmDrafts::class)->start($user, LlmTask::MealText, '2 roti canai', null);

    expect($draft->status)->toBe(LlmDraftStatus::Failed)
        ->and($draft->error)->toBe(LlmFailure::Unavailable)
        ->and($draft->result)->toBeNull();
});

it('marks the draft unavailable when no AI provider is configured', function () {
    config(['llm.driver' => null]);
    $user = User::factory()->create();

    $drafts = app(LlmDrafts::class);
    $draft = $drafts->start($user, LlmTask::MealText, '2 roti canai', null);

    expect($drafts->available())->toBeFalse()
        ->and($draft->status)->toBe(LlmDraftStatus::Failed)
        ->and($draft->error)->toBe(LlmFailure::Unavailable);
});

it('does nothing for a cancelled or finished draft', function () {
    $fake = fakeLlm();
    $failed = LlmDraft::factory()->create(['status' => LlmDraftStatus::Failed, 'error' => LlmFailure::Timeout]);

    dispatch_sync(new RunLlmDraft(999999));
    dispatch_sync(new RunLlmDraft($failed->id));

    expect($fake->calls())->toBe([])
        ->and($failed->fresh()?->error)->toBe(LlmFailure::Timeout);
});

it('reads a service receipt with its context', function () {
    $fake = fakeLlm();
    $user = User::factory()->create();

    $draft = app(LlmDrafts::class)->start($user, LlmTask::ServiceReceipt, null, UploadedFile::fake()->image('r.jpg'), [
        'services' => ['engine_oil' => 'Engine oil', 'oil_filter' => 'Oil filter'],
        'today' => '2026-12-22',
    ]);

    expect($draft->status)->toBe(LlmDraftStatus::Ready)
        ->and($draft->photo_path)->toStartWith("users/{$user->id}/receipts/")
        ->and($draft->result['items'])->toEqual([
            ['serviceKey' => 'engine_oil', 'cost' => 120],
            ['serviceKey' => 'oil_filter', 'cost' => 25],
        ])
        ->and($fake->calls()[0]['messages'][0]->text)->toContain('engine_oil: Engine oil');
});

it('prunes old drafts and their unsaved photos', function () {
    $disk = Storage::disk('local');
    $disk->put('users/1/meals/old.jpg', 'x');
    $disk->put('users/1/meals/saved.jpg', 'x');
    $disk->put('users/1/meals/new.jpg', 'x');
    $old = LlmDraft::factory()->create(['photo_path' => 'users/1/meals/old.jpg', 'created_at' => now()->subHours(25)]);
    $saved = LlmDraft::factory()->create([
        'photo_path' => 'users/1/meals/saved.jpg',
        'consumed_at' => now()->subHours(24),
        'created_at' => now()->subHours(25),
    ]);
    $new = LlmDraft::factory()->create(['photo_path' => 'users/1/meals/new.jpg', 'created_at' => now()->subHour()]);
    $day = LlmDraft::factory()->create(['created_at' => now()->subHours(23)]);

    $this->artisan('model:prune', ['--model' => [LlmDraft::class]])->assertSuccessful();

    expect(LlmDraft::query()->orderBy('id')->pluck('id')->all())->toBe([$new->id, $day->id])
        ->and(LlmDraft::query()->whereKey([$old->id, $saved->id])->exists())->toBeFalse();
    $disk->assertMissing('users/1/meals/old.jpg');
    $disk->assertExists('users/1/meals/saved.jpg');
    $disk->assertExists('users/1/meals/new.jpg');
});

it('deleting an account deletes all its photos', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $disk = Storage::disk('local');
    $disk->put("users/{$user->id}/meals/a.jpg", 'x');
    $disk->put("users/{$user->id}/receipts/b.jpg", 'x');
    $disk->put("users/{$other->id}/meals/c.jpg", 'x');
    LlmDraft::factory()->for($user)->create(['photo_path' => "users/{$user->id}/meals/a.jpg"]);

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

    expect($disk->directoryExists("users/{$user->id}"))->toBeFalse()
        ->and(LlmDraft::query()->count())->toBe(0);
    $disk->assertExists("users/{$other->id}/meals/c.jpg");
});

it('compares draft times in the database at the right instant', function () {
    $fresh = LlmDraft::factory()->create(['started_at' => now()->subSeconds(100)]);
    $stale = LlmDraft::factory()->create(['started_at' => now()->subSeconds(200)]);
    $cutoff = now()->subSeconds((int) config('llm.draft_stale_after_s'));

    expect(LlmDraft::query()->where('started_at', '<', $cutoff)->pluck('id')->all())->toBe([$stale->id])
        ->and(LlmDraft::query()->where('started_at', '>=', $cutoff)->pluck('id')->all())->toBe([$fresh->id])
        ->and($fresh->fresh()?->isStale(now()))->toBeFalse()
        ->and($stale->fresh()?->isStale(now()))->toBeTrue();
});
