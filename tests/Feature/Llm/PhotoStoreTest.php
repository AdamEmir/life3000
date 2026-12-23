<?php

use App\Modules\Llm\Services\PhotoStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

it('stores a photo in the user folder', function () {
    $path = app(PhotoStore::class)->store(7, UploadedFile::fake()->image('meal.jpg'), 'meals');

    expect($path)->toStartWith('users/7/meals/')->toEndWith('.jpg');
    Storage::disk('local')->assertExists($path);
});

it('deletes one photo or all of a user photos', function () {
    $store = app(PhotoStore::class);
    $one = $store->store(7, UploadedFile::fake()->image('a.jpg'), 'meals');
    $two = $store->store(7, UploadedFile::fake()->image('b.jpg'), 'receipts');
    $other = $store->store(8, UploadedFile::fake()->image('c.jpg'), 'meals');

    $store->delete($one);
    $store->delete(null);
    Storage::disk('local')->assertMissing($one);

    $store->deleteAllFor(7);
    Storage::disk('local')->assertMissing($two);
    Storage::disk('local')->assertExists($other);
});

it('serves a photo privately', function () {
    $path = app(PhotoStore::class)->store(7, UploadedFile::fake()->image('a.jpg'), 'meals');

    $response = app(PhotoStore::class)->response($path);

    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});
