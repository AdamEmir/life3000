<?php

use App\Models\User;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Services\LlmDrafts;
use App\Modules\Nutrition\Data\MealInput;
use App\Modules\Nutrition\Data\MealItemInput;
use App\Modules\Nutrition\Enums\MealSource;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Services\MealWriter;
use Illuminate\Support\Facades\Storage;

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
function aiMealPayload(array $overrides = []): array
{
    return [
        'client_key' => fake()->uuid(),
        'eaten_on' => '2026-12-22',
        'meal_type' => 'lunch',
        'foods' => [['name' => 'Roti canai', 'quantity' => '2', 'unit' => 'piece', 'kcal' => '620', 'ai_confidence' => '0.8']],
        ...$overrides,
    ];
}

/**
 * @return array<string, mixed>
 */
function mealResult(): array
{
    return ['foods' => [['name' => 'Roti canai', 'quantity' => 2, 'unit' => 'piece', 'kcal' => 620, 'proteinG' => 12, 'carbsG' => 80, 'fatG' => 26, 'confidence' => 0.8]]];
}

it('saves a reviewed text estimate as a text meal', function () {
    $user = User::factory()->create();
    $draft = readyDraft($user, LlmTask::MealText, mealResult());

    $this->actingAs($user)->post(route('food.meals.store'), aiMealPayload(['draft_id' => $draft->id]))
        ->assertSessionHasNoErrors();

    $meal = $user->meals()->with('items')->sole();
    expect($meal->source)->toBe(MealSource::TextAi)
        ->and($meal->items[0]->ai_confidence)->toBe('0.80')
        ->and($draft->refresh()->consumed_at)->not->toBeNull();
});

it('moves the photo to the meal', function () {
    $user = User::factory()->create();
    $path = "users/{$user->id}/meals/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $draft = readyDraft($user, LlmTask::MealPhoto, mealResult(), $path);

    $this->actingAs($user)->post(route('food.meals.store'), aiMealPayload(['draft_id' => $draft->id]))
        ->assertSessionHasNoErrors();

    $meal = $user->meals()->sole();
    expect($meal->photo_path)->toBe($path)->and($meal->source)->toBe(MealSource::PhotoAi);

    $this->get(route('food.index'))->assertInertia(fn ($page) => $page
        ->where('meals.0.hasPhoto', true)
        ->where('meals.0.items.0.aiConfidence', 0.8));
});

it('saves an AI meal once when posted twice', function () {
    $user = User::factory()->create();
    $path = "users/{$user->id}/meals/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $draft = readyDraft($user, LlmTask::MealPhoto, mealResult(), $path);
    $payload = aiMealPayload(['draft_id' => $draft->id]);

    $this->actingAs($user)->post(route('food.meals.store'), $payload)->assertSessionHasNoErrors();
    $this->post(route('food.meals.store'), $payload)->assertSessionHasNoErrors();

    $meal = $user->meals()->with('items')->sole();
    expect($meal->items)->toHaveCount(1)->and($meal->photo_path)->toBe($path);
});

it('gives a second meal from the same draft no photo', function () {
    $user = User::factory()->create();
    $path = "users/{$user->id}/meals/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $draft = readyDraft($user, LlmTask::MealPhoto, mealResult(), $path);

    $this->actingAs($user)->post(route('food.meals.store'), aiMealPayload(['draft_id' => $draft->id]));
    $this->post(route('food.meals.store'), aiMealPayload(['draft_id' => $draft->id]))->assertSessionHasNoErrors();

    $second = $user->meals()->latest('id')->first();
    expect($user->meals()->count())->toBe(2)
        ->and($second->photo_path)->toBeNull()
        ->and($second->source)->toBe(MealSource::PhotoAi);
});

it('ignores confidence without a draft', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.meals.store'), aiMealPayload())->assertSessionHasNoErrors();

    $meal = $user->meals()->with('items')->sole();
    expect($meal->items[0]->ai_confidence)->toBeNull()->and($meal->source)->toBe(MealSource::Manual);
});

it('keeps confidence when editing an AI meal only', function () {
    $user = User::factory()->create();
    $draft = readyDraft($user, LlmTask::MealText, mealResult());
    $this->actingAs($user)->post(route('food.meals.store'), aiMealPayload(['draft_id' => $draft->id]));
    $ai = $user->meals()->sole();

    $this->put(route('food.meals.update', $ai), aiMealPayload([
        'foods' => [['name' => 'Roti', 'quantity' => '1', 'kcal' => '300', 'ai_confidence' => '0.7']],
    ]))->assertSessionHasNoErrors();
    expect($ai->items()->sole()->ai_confidence)->toBe('0.70')
        ->and($ai->refresh()->source)->toBe(MealSource::TextAi);

    $this->post(route('food.meals.store'), aiMealPayload());
    $manual = $user->meals()->latest('id')->first();
    $this->put(route('food.meals.update', $manual), aiMealPayload())->assertSessionHasNoErrors();
    expect($manual->items()->sole()->ai_confidence)->toBeNull();

    $other = readyDraft($user, LlmTask::MealText, mealResult());
    $this->put(route('food.meals.update', $ai), aiMealPayload(['draft_id' => $other->id]))
        ->assertSessionHasErrors('draft_id');
});

it('refuses another user draft or a receipt draft', function () {
    $user = User::factory()->create();
    $foreign = readyDraft(User::factory()->create(), LlmTask::MealText, mealResult());
    $receipt = readyDraft($user, LlmTask::ServiceReceipt, []);
    $pending = LlmDraft::factory()->for($user)->create([
        'task' => LlmTask::MealText, 'status' => LlmDraftStatus::Pending, 'started_at' => now(),
    ]);

    foreach ([$foreign, $receipt, $pending] as $draft) {
        $this->actingAs($user)->post(route('food.meals.store'), aiMealPayload(['draft_id' => $draft->id]))
            ->assertSessionHasErrors('draft_id');
    }

    expect($user->meals()->count())->toBe(0);
});

it('lets only one save take a draft photo', function () {
    $user = User::factory()->create();
    $path = "users/{$user->id}/meals/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $draft = readyDraft($user, LlmTask::MealPhoto, mealResult(), $path);
    $item = new MealItemInput('Roti', '1', null, 300, '0', '0', '0', '0.8');
    $input = fn () => new MealInput((string) fake()->uuid(), '2026-12-22', MealType::Lunch, null, MealSource::PhotoAi, [$item], $path, $draft->id);

    $first = app(MealWriter::class)->create($user, $input());
    $second = app(MealWriter::class)->create($user, $input());

    expect($first->photo_path)->toBe($path)
        ->and($second->photo_path)->toBeNull()
        ->and($draft->refresh()->consumed_at)->not->toBeNull();
});

it('keeps the photo of a saved meal through prune and cancel', function () {
    $user = User::factory()->create();
    $path = "users/{$user->id}/meals/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $draft = readyDraft($user, LlmTask::MealPhoto, mealResult(), $path);
    $this->actingAs($user)->post(route('food.meals.store'), aiMealPayload(['draft_id' => $draft->id]))->assertSessionHasNoErrors();
    $meal = $user->meals()->sole();

    $draft->forceFill(['created_at' => now()->subHours(25)])->save();
    $this->artisan('model:prune', ['--model' => [LlmDraft::class]])->assertSuccessful();
    Storage::disk('local')->assertExists($path);

    $again = readyDraft($user, LlmTask::MealPhoto, mealResult(), $path);
    $again->forceFill(['consumed_at' => now()])->save();
    app(LlmDrafts::class)->cancel($again);
    Storage::disk('local')->assertExists($path);
    $this->get(route('food.meals.photo', $meal))->assertOk();
});
