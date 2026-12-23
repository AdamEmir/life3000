<?php

use App\Models\User;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmTask;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo('2026-12-22 04:00:00');
    fakeLlm();
});

it('estimates a meal from text', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('food.estimates.text'), ['text' => ' 2 roti canai  and teh tarik '])
        ->assertStatus(202)
        ->assertJsonPath('status', 'ready')
        ->assertJsonCount(2, 'result.foods');

    $draft = $user->llmDrafts()->sole();
    expect($draft->input_text)->toBe('2 roti canai and teh tarik')
        ->and($draft->task)->toBe(LlmTask::MealText)
        ->and($draft->status)->toBe(LlmDraftStatus::Ready);
});

it('estimates a meal from a photo', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('food.estimates.photo'), [
        'photo' => UploadedFile::fake()->image('meal.jpg', 1024, 768),
    ])->assertStatus(202);

    $draft = $user->llmDrafts()->sole();
    expect($draft->task)->toBe(LlmTask::MealPhoto)
        ->and($draft->photo_path)->toStartWith("users/{$user->id}/meals/");
    Storage::disk('local')->assertExists($draft->photo_path);
});

it('keeps a note typed with the photo, and runs the same estimate without one', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('food.estimates.photo'), [
        'photo' => UploadedFile::fake()->image('meal.jpg'),
        'text' => '  2 pieces of  chicken, half the rice ',
    ])->assertStatus(202)->assertJsonPath('status', 'ready');
    expect($user->llmDrafts()->sole()->input_text)->toBe('2 pieces of chicken, half the rice');

    $user->llmDrafts()->delete();
    $this->actingAs($user)->postJson(route('food.estimates.photo'), [
        'photo' => UploadedFile::fake()->image('meal.jpg'),
        'text' => '   ',
    ])->assertStatus(202);
    expect($user->llmDrafts()->sole()->input_text)->toBeNull();
});

it('refuses a photo note that is too long', function () {
    $this->actingAs(User::factory()->create())->postJson(route('food.estimates.photo'), [
        'photo' => UploadedFile::fake()->image('meal.jpg'),
        'text' => str_repeat('a', 1001),
    ])->assertStatus(422)->assertJsonValidationErrors('text');
});

it('refuses an empty description or a non-image', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->postJson(route('food.estimates.text'), ['text' => ''])->assertUnprocessable()->assertJsonValidationErrors('text');
    $this->postJson(route('food.estimates.text'), ['text' => str_repeat('a', 1001)])->assertUnprocessable()->assertJsonValidationErrors('text');
    $this->postJson(route('food.estimates.photo'), ['photo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
        ->assertUnprocessable()->assertJsonValidationErrors('photo');
    $this->postJson(route('food.estimates.photo'), ['photo' => UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg')])
        ->assertUnprocessable()->assertJsonValidationErrors('photo');

    expect($user->llmDrafts()->count())->toBe(0);
});

it('tells the user when the limit is reached', function () {
    config(['llm.limits.meal_text' => 1]);
    $this->actingAs(User::factory()->create());

    $this->postJson(route('food.estimates.text'), ['text' => 'roti canai'])->assertStatus(202);
    $response = $this->postJson(route('food.estimates.text'), ['text' => 'roti canai'])->assertUnprocessable();

    expect($response->json('errors.text.0'))->toContain('limit');
});

it('is not offered without a provider', function () {
    config(['llm.driver' => null]);
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->postJson(route('food.estimates.text'), ['text' => 'roti canai'])->assertNotFound();
    $this->postJson(route('food.estimates.text'), ['text' => ''])->assertNotFound();
    $this->postJson(route('food.estimates.photo'), ['photo' => UploadedFile::fake()->image('meal.jpg')])->assertNotFound();
    $this->get(route('food.index'))->assertInertia(fn ($page) => $page->where('aiAvailable', false));

    config(['llm.driver' => 'fake']);
    $this->get(route('food.index'))->assertInertia(fn ($page) => $page->where('aiAvailable', true));
});
