<?php

use App\Models\User;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Nutrition\Enums\MealSource;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo('2026-12-22 04:00:00');
    fakeLlm();

    $this->rows = [
        ['name' => 'Nasi lemak', 'quantity' => '1', 'unit' => 'plate', 'kcal' => '650', 'protein_g' => '18', 'carbs_g' => '80', 'fat_g' => '28'],
        ['name' => 'Fried egg', 'quantity' => '1', 'unit' => 'piece', 'kcal' => '90', 'protein_g' => '', 'carbs_g' => '0,5', 'fat_g' => 'abc'],
    ];
});

/**
 * The fixed estimate as a draft result.
 *
 * @return array<string, mixed>
 */
function refineResult(): array
{
    return ['foods' => [['name' => 'Nasi lemak', 'quantity' => 1, 'unit' => 'plate', 'kcal' => 480, 'proteinG' => 12, 'carbsG' => 48, 'fatG' => 24, 'confidence' => 0.6]]];
}

/**
 * A Save payload with the fixed rows.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function refinedMealPayload(array $overrides = []): array
{
    return [
        'client_key' => fake()->uuid(),
        'eaten_on' => '2026-12-22',
        'meal_type' => 'lunch',
        'foods' => [['name' => 'Nasi lemak', 'quantity' => '1', 'unit' => 'plate', 'kcal' => '480', 'protein_g' => '12', 'carbs_g' => '48', 'fat_g' => '24', 'ai_confidence' => '0.6']],
        ...$overrides,
    ];
}

it('fixes the rows with a correction', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('food.estimates.refine'), ['correction' => '  no egg ,  half the rice ', 'foods' => $this->rows])
        ->assertStatus(202)
        ->assertJsonPath('status', 'ready')
        ->assertJsonCount(1, 'result.foods')
        ->assertJsonPath('result.foods.0.name', 'Nasi lemak')
        ->assertJsonPath('result.foods.0.reasoning.portion', fn (string $portion) => str_starts_with($portion, '1 plate'));

    $draft = $user->llmDrafts()->sole();
    expect($draft->task)->toBe(LlmTask::RefineMeal)
        ->and($draft->getRawOriginal('task'))->toBe('refine_meal')
        ->and($draft->input_text)->toBe('no egg , half the rice')
        ->and($draft->photo_path)->toBeNull();
});

it('sends the rows as typed, unreadable numbers as null', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->postJson(route('food.estimates.refine'), ['correction' => 'no egg', 'foods' => $this->rows])->assertStatus(202);

    expect($user->llmDrafts()->sole()->context['foods'][1])->toEqual([
        'name' => 'Fried egg', 'quantity' => 1.0, 'unit' => 'piece', 'kcal' => 90, 'protein_g' => null, 'carbs_g' => 0.5, 'fat_g' => null,
    ]);

    $rows = $this->rows;
    $rows[0]['kcal'] = '1,200';
    $rows[1]['kcal'] = '9000';
    $this->postJson(route('food.estimates.refine'), ['correction' => 'no egg', 'foods' => $rows])->assertStatus(202);

    $foods = $user->llmDrafts()->latest('id')->first()->context['foods'];
    expect($foods[0]['kcal'])->toBe(1200)->and($foods[1]['kcal'])->toBeNull();
});

it('refuses a correction that is too short or too long', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->postJson(route('food.estimates.refine'), ['correction' => ' a ', 'foods' => $this->rows])
        ->assertUnprocessable()->assertJsonValidationErrors('correction');
    $this->postJson(route('food.estimates.refine'), ['correction' => str_repeat('a', 501), 'foods' => $this->rows])
        ->assertUnprocessable()->assertJsonValidationErrors('correction');
    $this->postJson(route('food.estimates.refine'), ['correction' => 'no egg'])
        ->assertUnprocessable()->assertJsonValidationErrors('foods');
    $this->postJson(route('food.estimates.refine'), ['correction' => 'no egg', 'foods' => array_fill(0, 31, $this->rows[0])])
        ->assertUnprocessable()->assertJsonValidationErrors('foods');

    expect($user->llmDrafts()->count())->toBe(0);
});

it('works from the correction alone when there are no rows or every row is blank', function (array $foods) {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('food.estimates.refine'), ['correction' => 'two roti canai', 'foods' => $foods])
        ->assertStatus(202);

    expect($user->llmDrafts()->sole()->context['foods'])->toBe([]);
})->with([
    'no rows' => [[]],
    'blank rows' => [[['name' => '', 'quantity' => '', 'unit' => '', 'kcal' => '', 'protein_g' => '', 'carbs_g' => '', 'fat_g' => '']]],
]);

it('sends a row without a name for the AI to name', function (string $name) {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->postJson(route('food.estimates.refine'), ['correction' => 'it was a curry puff', 'foods' => [
        ['name' => $name, 'quantity' => '1', 'unit' => '', 'kcal' => '150'],
        ['name' => $name, 'quantity' => '', 'unit' => 'piece', 'kcal' => 'abc', 'protein_g' => ''],
        $this->rows[0],
    ]])->assertStatus(202);

    expect($user->llmDrafts()->sole()->context['foods'])->toEqual([
        ['name' => null, 'quantity' => 1.0, 'unit' => null, 'kcal' => 150, 'protein_g' => null, 'carbs_g' => null, 'fat_g' => null],
        ['name' => 'Nasi lemak', 'quantity' => 1.0, 'unit' => 'plate', 'kcal' => 650, 'protein_g' => 18.0, 'carbs_g' => 80.0, 'fat_g' => 28.0],
    ]);
})->with(['empty' => [''], 'spaces' => ['   '], 'tab and newline' => ["\t\n"]]);

it('shares the meal text limit', function () {
    config(['llm.limits.meal_text' => 1]);
    $this->actingAs(User::factory()->create());

    $this->postJson(route('food.estimates.text'), ['text' => 'nasi lemak'])->assertStatus(202);
    $response = $this->postJson(route('food.estimates.refine'), ['correction' => 'no egg', 'foods' => $this->rows])
        ->assertUnprocessable();

    expect($response->json('errors.correction.0'))->toContain('limit');
});

it('is not offered without a provider', function () {
    config(['llm.driver' => null]);
    $this->actingAs(User::factory()->create());

    $this->postJson(route('food.estimates.refine'), ['correction' => 'no egg', 'foods' => $this->rows])->assertNotFound();
    $this->postJson(route('food.estimates.refine'), ['correction' => ''])->assertNotFound();
});

it('keeps the photo estimate as the draft after a fix', function () {
    $user = User::factory()->create();
    $path = "users/{$user->id}/meals/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $photo = readyDraft($user, LlmTask::MealPhoto, refineResult(), $path);
    $fix = readyDraft($user, LlmTask::RefineMeal, refineResult());

    $this->actingAs($user)->post(route('food.meals.store'), refinedMealPayload(['draft_id' => $photo->id, 'foods' => [['name' => 'Fixed rice', 'quantity' => '1', 'unit' => 'plate', 'kcal' => '530']]]))
        ->assertSessionHasNoErrors();

    $meal = $user->meals()->sole();
    expect($meal->source)->toBe(MealSource::PhotoAi)
        ->and($meal->photo_path)->toBe($path)
        ->and($meal->items()->sole()->only(['name', 'kcal']))->toBe(['name' => 'Fixed rice', 'kcal' => 530])
        ->and($fix->refresh()->consumed_at)->toBeNull();
});

it('saves manual rows fixed by AI as a text meal', function () {
    $user = User::factory()->create();
    $fix = readyDraft($user, LlmTask::RefineMeal, refineResult());

    $this->actingAs($user)->post(route('food.meals.store'), refinedMealPayload(['draft_id' => $fix->id]))
        ->assertSessionHasNoErrors();

    $meal = $user->meals()->with('items')->sole();
    expect($meal->source)->toBe(MealSource::TextAi)
        ->and($meal->photo_path)->toBeNull()
        ->and($meal->items[0]->ai_confidence)->toBe('0.60')
        ->and($fix->refresh()->consumed_at)->not->toBeNull();
});

it('keeps the source when a saved meal is fixed', function () {
    $user = User::factory()->create();
    $path = "users/{$user->id}/meals/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $photo = readyDraft($user, LlmTask::MealPhoto, refineResult(), $path);
    $this->actingAs($user)->post(route('food.meals.store'), refinedMealPayload());
    $this->post(route('food.meals.store'), refinedMealPayload(['draft_id' => $photo->id]));
    [$manual, $photoMeal] = $user->meals()->orderBy('id')->get()->all();

    foreach ([$manual, $photoMeal] as $meal) {
        $this->put(route('food.meals.update', $meal), refinedMealPayload())->assertSessionHasNoErrors();
    }

    expect($manual->refresh()->source)->toBe(MealSource::Manual)
        ->and($manual->photo_path)->toBeNull()
        ->and($photoMeal->refresh()->source)->toBe(MealSource::PhotoAi)
        ->and($photoMeal->photo_path)->toBe($path);

    $fix = readyDraft($user, LlmTask::RefineMeal, refineResult());
    $this->put(route('food.meals.update', $manual), refinedMealPayload(['draft_id' => $fix->id]))
        ->assertSessionHasErrors('draft_id');
    expect($manual->refresh()->source)->toBe(MealSource::Manual);
});

it('refuses another user fix draft or a pending one', function () {
    $user = User::factory()->create();
    $foreign = readyDraft(User::factory()->create(), LlmTask::RefineMeal, refineResult());
    $pending = LlmDraft::factory()->for($user)->create([
        'task' => LlmTask::RefineMeal, 'status' => LlmDraftStatus::Pending, 'started_at' => now(),
    ]);

    foreach ([$foreign, $pending] as $draft) {
        $this->actingAs($user)->post(route('food.meals.store'), refinedMealPayload(['draft_id' => $draft->id]))
            ->assertSessionHasErrors('draft_id');
    }

    expect($user->meals()->count())->toBe(0);
});
