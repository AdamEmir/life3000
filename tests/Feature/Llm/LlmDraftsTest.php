<?php

use App\Models\User;
use App\Modules\Llm\Data\LlmDraftData;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use App\Modules\Llm\Jobs\RunLlmDraft;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Services\LlmDrafts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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
    $fresh = LlmDraft::factory()->create(['started_at' => now()->subSeconds((int) config('llm.draft_stale_after_s') - 50)]);
    $stale = LlmDraft::factory()->create(['started_at' => now()->subSeconds((int) config('llm.draft_stale_after_s') + 50)]);
    $cutoff = now()->subSeconds((int) config('llm.draft_stale_after_s'));

    expect(LlmDraft::query()->where('started_at', '<', $cutoff)->pluck('id')->all())->toBe([$stale->id])
        ->and(LlmDraft::query()->where('started_at', '>=', $cutoff)->pluck('id')->all())->toBe([$fresh->id])
        ->and($fresh->fresh()?->isStale(now()))->toBeFalse()
        ->and($stale->fresh()?->isStale(now()))->toBeTrue();
});

/**
 * The foods a fix starts from, in the draft context shape.
 *
 * @return array{foods: list<array<string, mixed>>}
 */
function fixContext(): array
{
    return ['foods' => [['name' => 'Nasi lemak', 'quantity' => 1.0, 'unit' => 'plate', 'kcal' => 650, 'protein_g' => 18.0, 'carbs_g' => 80.0, 'fat_g' => 28.0]]];
}

it('runs a fix without a photo', function () {
    Queue::fake();
    $user = User::factory()->create();

    $draft = app(LlmDrafts::class)->start($user, LlmTask::RefineMeal, 'no egg', UploadedFile::fake()->image('a.jpg'), fixContext());

    expect($draft->photo_path)->toBeNull()
        ->and($draft->context)->toEqual(fixContext())
        ->and(Storage::disk('local')->allFiles())->toBe([]);
    Queue::assertPushed(RunLlmDraft::class, fn (RunLlmDraft $job) => $job->draftId === $draft->id);
});

it('runs a fix on the foods in its context', function () {
    $fake = fakeLlm();
    $user = User::factory()->create();

    $draft = app(LlmDrafts::class)->start($user, LlmTask::RefineMeal, 'no egg', null, fixContext());

    expect($draft->status)->toBe(LlmDraftStatus::Ready)
        ->and($draft->result['foods'][0]['name'])->toBe('Nasi lemak')
        ->and($draft->result['foods'][0]['kcal'])->toBe(480)
        ->and($fake->calls()[0]['messages'][1]->text)->toContain('"name":"Nasi lemak"')
        ->and($fake->calls()[0]['messages'][2]->text)->toBe('no egg');
});

it('fails a fix whose correction asks to fail', function () {
    fakeLlm();
    $user = User::factory()->create();

    $draft = app(LlmDrafts::class)->start($user, LlmTask::RefineMeal, 'no egg [fail]', null, fixContext());

    expect($draft->status)->toBe(LlmDraftStatus::Failed)
        ->and($draft->error)->toBe(LlmFailure::Unavailable);
});

it('counts a fix against the meal text limit', function () {
    Queue::fake();
    config(['llm.limits.meal_text' => 2]);
    $user = User::factory()->create();
    $drafts = app(LlmDrafts::class);

    $drafts->start($user, LlmTask::MealText, '2 roti canai', null);
    $drafts->start($user, LlmTask::RefineMeal, 'only one', null, fixContext());

    foreach ([LlmTask::MealText, LlmTask::RefineMeal] as $task) {
        expect(fn () => $drafts->start($user, $task, 'again', null, fixContext()))->toThrow(LlmRateLimited::class);
    }

    expect($drafts->start($user, LlmTask::MealPhoto, null, UploadedFile::fake()->image('a.jpg'))->status)
        ->toBe(LlmDraftStatus::Pending);
});

it('fails a fix that removes every food', function () {
    fakeLlm()->respondWith('{"foods":[]}');
    $user = User::factory()->create();

    $draft = app(LlmDrafts::class)->start($user, LlmTask::RefineMeal, 'no food', null, fixContext());

    expect($draft->status)->toBe(LlmDraftStatus::Failed)
        ->and($draft->error)->toBe(LlmFailure::NothingFound)
        ->and(LlmDraftData::fromDraft($draft)->message)->toBe('No food left after that fix. Try describing the change differently.');
});

it('runs a fix with an unreadable context as no foods', function () {
    $fake = fakeLlm();
    $user = User::factory()->create();

    app(LlmDrafts::class)->start($user, LlmTask::RefineMeal, 'no egg', null, ['foods' => [
        'x',
        ['kcal' => 90.0],
        ['name' => 'Roti', 'kcal' => 'abc'],
        ['name' => 7, 'kcal' => 90.5, 'unit' => 'piece'],
        ['name' => '', 'quantity' => 'x'],
    ]]);
    app(LlmDrafts::class)->start($user, LlmTask::RefineMeal, 'no egg', null, ['foods' => 'x']);

    expect(json_decode(substr($fake->calls()[0]['messages'][1]->text, strlen("Current foods:\n")), true))->toBe([
        ['name' => null, 'quantity' => null, 'unit' => null, 'kcal' => 90, 'protein_g' => null, 'carbs_g' => null, 'fat_g' => null],
        ['name' => 'Roti', 'quantity' => null, 'unit' => null, 'kcal' => null, 'protein_g' => null, 'carbs_g' => null, 'fat_g' => null],
    ])->and($fake->calls()[1]['messages'][1]->text)->toBe("Current foods:\n[]");
});

it('keeps a whole kcal the database hands back as a float', function () {
    $fake = fakeLlm();
    $draft = LlmDraft::factory()->for(User::factory()->create())->create([
        'task' => LlmTask::RefineMeal, 'status' => LlmDraftStatus::Pending, 'input_text' => 'no egg', 'started_at' => now(),
    ]);
    DB::table('llm_drafts')->where('id', $draft->id)->update(['context' => '{"foods":[{"name":"Fried egg","kcal":90.0},{"name":"Roti","kcal":90.5}]}']);
    expect($draft->refresh()->context['foods'][0]['kcal'])->toBe(90.0);

    dispatch_sync(new RunLlmDraft($draft->id));

    $sent = json_decode(substr($fake->calls()[0]['messages'][1]->text, strlen("Current foods:\n")), true);
    expect(array_column($sent, 'kcal'))->toBe([90, null]);
});
