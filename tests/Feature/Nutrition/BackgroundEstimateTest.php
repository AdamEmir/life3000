<?php

use App\Models\User;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Jobs\RunLlmDraft;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Nutrition\Enums\MealSource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo('2026-12-22 04:00:00');
    fakeLlm();
});

/**
 * What the meal form sends when its sheet closes during an estimate.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function backgroundPayload(array $overrides = []): array
{
    return ['meal_type' => 'dinner', 'eaten_on' => '2026-12-21', 'client_key' => fake()->uuid(), ...$overrides];
}

/**
 * Start a text estimate that stays pending (its job is held back), as when the AI is still thinking.
 */
function pendingEstimate(User $user, string $text = '2 roti canai'): LlmDraft
{
    Queue::fake();
    test()->actingAs($user)->postJson(route('food.estimates.text'), ['text' => $text])->assertStatus(202);

    return $user->llmDrafts()->sole();
}

it('saves the meal by itself when the estimate finishes after the sheet closed', function () {
    $user = User::factory()->create();
    $draft = pendingEstimate($user);

    $this->post(route('food.estimates.background', $draft->id), backgroundPayload())->assertRedirect();
    expect($user->meals()->count())->toBe(0);

    (new RunLlmDraft($draft->id))->handle();

    $meal = $user->meals()->with('items')->sole();
    expect($meal->meal_type->value)->toBe('dinner')
        ->and($meal->eaten_on->toDateString())->toBe('2026-12-21')
        ->and($meal->source)->toBe(MealSource::TextAi)
        ->and($meal->items)->toHaveCount(2)
        ->and($meal->items[0]->name)->toBe('Roti canai')
        ->and($meal->items[0]->ai_confidence)->not->toBeNull()
        ->and($meal->items[0]->ai_reasoning['portion'])->not->toBeNull()
        ->and($meal->items[0]->sodium_mg)->toBe(700)
        ->and($draft->fresh()->consumed_at)->not->toBeNull();
});

it('saves at once when the estimate was already ready', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('food.estimates.text'), ['text' => '2 roti canai'])->assertStatus(202);
    $draft = $user->llmDrafts()->sole();
    expect($draft->status)->toBe(LlmDraftStatus::Ready);

    $this->post(route('food.estimates.background', $draft->id), backgroundPayload())->assertRedirect();

    expect($user->meals()->sole()->items()->count())->toBe(2);
});

it('saves one meal however often it is asked', function () {
    $user = User::factory()->create();
    $draft = pendingEstimate($user);
    $payload = backgroundPayload();

    $this->post(route('food.estimates.background', $draft->id), $payload);
    (new RunLlmDraft($draft->id))->handle();
    $this->post(route('food.estimates.background', $draft->id), $payload);

    expect($user->meals()->count())->toBe(1);
});

it('keeps the photo of a photo estimate', function () {
    $user = User::factory()->create();
    Queue::fake();
    $this->actingAs($user)->postJson(route('food.estimates.photo'), [
        'photo' => UploadedFile::fake()->image('meal.jpg'),
        'text' => 'half the rice',
    ])->assertStatus(202);
    $draft = $user->llmDrafts()->sole();

    $this->post(route('food.estimates.background', $draft->id), backgroundPayload());
    (new RunLlmDraft($draft->id))->handle();

    $meal = $user->meals()->sole();
    expect($meal->source)->toBe(MealSource::PhotoAi)
        ->and($meal->photo_path)->toBe($draft->photo_path);
    Storage::disk('local')->assertExists($meal->photo_path);
});

it('shows a running or failed estimate on the food page of its day, under its meal', function () {
    $user = User::factory()->create();
    $draft = pendingEstimate($user);
    $this->post(route('food.estimates.background', $draft->id), backgroundPayload());

    $this->get(route('food.index', ['date' => '2026-12-21']))->assertInertia(fn ($page) => $page
        ->has('estimates', 1)
        ->where('estimates.0.id', $draft->id)
        ->where('estimates.0.mealType', 'dinner')
        ->where('estimates.0.status', 'pending')
        ->where('estimates.0.message', null)
        ->has('estimates.0.startedAt'));
    $this->get(route('food.index', ['date' => '2026-12-22']))->assertInertia(fn ($page) => $page->has('estimates', 0));

    $draft->markFailed(LlmFailure::Timeout);

    $this->get(route('food.index', ['date' => '2026-12-21']))->assertInertia(fn ($page) => $page
        ->where('estimates.0.status', 'failed')
        ->where('estimates.0.message', LlmFailure::Timeout->message(LlmTask::MealText)));
});

it('stops showing the estimate once its meal is saved', function () {
    $user = User::factory()->create();
    $draft = pendingEstimate($user);
    $this->post(route('food.estimates.background', $draft->id), backgroundPayload());
    (new RunLlmDraft($draft->id))->handle();

    $this->get(route('food.index', ['date' => '2026-12-21']))->assertInertia(fn ($page) => $page
        ->has('estimates', 0)
        ->has('meals', 1));
});

it('still saves by itself after a retry of a failed estimate', function () {
    $user = User::factory()->create();
    $draft = pendingEstimate($user);
    $this->post(route('food.estimates.background', $draft->id), backgroundPayload());
    $draft->markFailed(LlmFailure::Timeout);

    $this->postJson(route('llm.drafts.retry', $draft->id))->assertStatus(202);
    (new RunLlmDraft($draft->id))->handle();

    expect($user->meals()->count())->toBe(1);
});

it('never saves an estimate nobody closed the sheet on', function () {
    $user = User::factory()->create();
    $draft = pendingEstimate($user);

    (new RunLlmDraft($draft->id))->handle();

    expect($draft->fresh()->status)->toBe(LlmDraftStatus::Ready)
        ->and($user->meals()->count())->toBe(0);
});

it('refuses another user\'s draft, a fix and a bad day or meal', function () {
    $owner = User::factory()->create();
    $draft = pendingEstimate($owner);
    $fix = readyDraft($owner, LlmTask::RefineMeal, ['foods' => []]);

    $this->actingAs(User::factory()->create())
        ->post(route('food.estimates.background', $draft->id), backgroundPayload())
        ->assertNotFound();

    $this->actingAs($owner)->post(route('food.estimates.background', $fix->id), backgroundPayload())->assertNotFound();

    $this->post(route('food.estimates.background', $draft->id), backgroundPayload(['eaten_on' => '2026-12-23']))
        ->assertSessionHasErrors('eaten_on');
    $this->post(route('food.estimates.background', $draft->id), backgroundPayload(['meal_type' => 'brunch']))
        ->assertSessionHasErrors('meal_type');
    $this->post(route('food.estimates.background', $draft->id), backgroundPayload(['client_key' => 'x']))
        ->assertSessionHasErrors('client_key');

    expect($draft->fresh()->context)->toBeNull();
});
