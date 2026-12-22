<?php

use App\Models\User;
use App\Modules\Nutrition\Models\Meal;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo('2026-12-22 04:00:00');
    fakeLlm();
});

it('shows a meal photo to its owner only', function () {
    $user = User::factory()->create();
    $path = "users/{$user->id}/meals/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $meal = Meal::factory()->for($user)->create(['photo_path' => $path]);
    $bare = Meal::factory()->for($user)->create();

    $response = $this->actingAs($user)->get(route('food.meals.photo', $meal))->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('image/jpeg')
        ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');

    $this->get(route('food.meals.photo', $bare))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('food.meals.photo', $meal))->assertNotFound();
});

it('deleting a meal deletes its photo', function () {
    $user = User::factory()->create();
    $path = "users/{$user->id}/meals/x.jpg";
    Storage::disk('local')->put($path, 'img');
    $meal = Meal::factory()->for($user)->create(['photo_path' => $path]);

    $this->actingAs($user)->delete(route('food.meals.destroy', $meal));

    Storage::disk('local')->assertMissing($path);
});

it('answers 404 when the photo file is missing', function () {
    $user = User::factory()->create();
    $meal = Meal::factory()->for($user)->create(['photo_path' => "users/{$user->id}/meals/gone.jpg"]);

    $this->actingAs($user)->get(route('food.meals.photo', $meal))->assertNotFound();
});
