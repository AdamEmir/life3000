<?php

use App\Models\User;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Nutrition\Models\MealItem;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo('2026-12-22 04:00:00');
    fakeLlm();
});

/**
 * @return array<string, mixed>
 */
function reasoningNotes(): array
{
    return ['portion' => '2 pieces, about 200 g', 'grams' => 200, 'kcal' => 'About 310 kcal a piece.', 'protein' => 'Flour.', 'carbs' => 'Flour.', 'fat' => 'Ghee.',
        'sugar' => 'Hardly any.', 'addedSugar' => 'None in the dough.', 'fibre' => 'White flour.', 'sodium' => 'Salt in the dough.', 'scale' => 1.5];
}

/**
 * @param  array<string, mixed>  $food  Fields to add to the one food
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function reasoningPayload(array $food = [], array $overrides = []): array
{
    return [
        'client_key' => fake()->uuid(),
        'eaten_on' => '2026-12-22',
        'meal_type' => 'lunch',
        'foods' => [['name' => 'Roti canai', 'quantity' => '2', 'unit' => 'piece', 'kcal' => '620', 'ai_confidence' => '0.9', ...$food]],
        ...$overrides,
    ];
}

it('saves and shows the AI notes of each food', function () {
    $user = User::factory()->create();
    $draft = readyDraft($user, LlmTask::MealText, ['foods' => []]);

    $this->actingAs($user)->post(route('food.meals.store'), reasoningPayload(['ai_reasoning' => reasoningNotes()], ['draft_id' => $draft->id]))
        ->assertSessionHasNoErrors();

    expect($user->meals()->sole()->items()->sole()->ai_reasoning)->toEqual(reasoningNotes());

    $this->get(route('food.index'))->assertInertia(fn ($page) => $page
        ->where('meals.0.items.0.aiReasoning.portion', '2 pieces, about 200 g')
        ->where('meals.0.items.0.aiReasoning.kcal', 'About 310 kcal a piece.')
        ->where('meals.0.items.0.aiReasoning.protein', 'Flour.')
        ->where('meals.0.items.0.aiReasoning.carbs', 'Flour.')
        ->where('meals.0.items.0.aiReasoning.fat', 'Ghee.')
        ->where('meals.0.items.0.aiReasoning.scale', 1.5));
});

it('saves a food without notes', function (array $food) {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.meals.store'), reasoningPayload($food))->assertSessionHasNoErrors();

    expect($user->meals()->sole()->items()->sole()->ai_reasoning)->toBeNull();
    $this->get(route('food.index'))->assertInertia(fn ($page) => $page->where('meals.0.items.0.aiReasoning', null));
})->with([
    'absent' => [[]],
    'null' => [['ai_reasoning' => null]],
    'blank' => [['ai_reasoning' => ['portion' => '  ', 'kcal' => '']]],
]);

it('keeps notes without a draft', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.meals.store'), reasoningPayload(['ai_reasoning' => reasoningNotes()]))
        ->assertSessionHasNoErrors();

    $item = $user->meals()->sole()->items()->sole();
    expect($item->ai_reasoning)->toEqual(reasoningNotes())->and($item->ai_confidence)->toBeNull();
});

it('refuses AI notes that are not the expected shape', function (mixed $notes, string $key) {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('food.meals.store'), reasoningPayload(['ai_reasoning' => $notes]))
        ->assertSessionHasErrors($key);

    expect($user->meals()->count())->toBe(0);
})->with([
    'extra key' => [['extra' => 'x'], 'foods.0.ai_reasoning'],
    'text' => ['just text', 'foods.0.ai_reasoning'],
    'long kcal' => [['kcal' => str_repeat('a', 201)], 'foods.0.ai_reasoning.kcal'],
    'long portion' => [['portion' => str_repeat('a', 121)], 'foods.0.ai_reasoning.portion'],
    'nested fat' => [['fat' => ['nested']], 'foods.0.ai_reasoning.fat'],
    'scale zero' => [['scale' => 0], 'foods.0.ai_reasoning.scale'],
    'scale 101' => [['scale' => 101], 'foods.0.ai_reasoning.scale'],
]);

it('replaces the notes when editing', function () {
    $user = User::factory()->create();
    $meal = Meal::factory()->for($user)->create(['eaten_on' => '2026-12-22']);
    MealItem::factory()->for($meal)->create(['ai_reasoning' => reasoningNotes()]);
    $other = ['portion' => 'One bowl', 'kcal' => 'Rice.', 'protein' => null, 'carbs' => null, 'fat' => null, 'scale' => 2.0];
    $put = fn (array $food) => $this->actingAs($user)->put(route('food.meals.update', $meal), reasoningPayload($food, ['client_key' => null]));
    $stored = fn () => $meal->items()->sole()->ai_reasoning;
    // Notes from before sugar, fibre and sodium still save; the lines they lack are stored empty.
    $saved = [...$other, 'grams' => null, 'sugar' => null, 'addedSugar' => null, 'fibre' => null, 'sodium' => null];

    $put(['ai_reasoning' => $other])->assertSessionHasNoErrors();
    expect($stored())->toEqual($saved);

    $put([])->assertSessionHasNoErrors();
    expect($stored())->toBeNull();

    $put(['ai_reasoning' => $other])->assertSessionHasNoErrors();
    $put(['ai_reasoning' => ['extra' => 'x']])->assertSessionHasErrors('foods.0.ai_reasoning');
    expect($stored())->toEqual($saved);
});
