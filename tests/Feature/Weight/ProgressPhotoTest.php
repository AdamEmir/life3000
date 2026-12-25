<?php

use App\Models\User;
use App\Modules\Weight\Models\ProgressPhoto;
use App\Modules\Weight\Services\ProgressPhotoStore;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo('2026-12-25 04:00:00');
});

afterEach(function () {
    foreach (tempPhotoFiles() as $file) {
        @unlink($file);
    }
    tempPhotoFiles(reset: true);
});

/**
 * The temp files made by this test, so they can be removed afterwards.
 *
 * @return list<string>
 */
function tempPhotoFiles(?string $add = null, bool $reset = false): array
{
    static $files = [];
    if ($reset) {
        $files = [];
    }
    if ($add !== null) {
        $files[] = $add;
    }

    return $files;
}

/** Write bytes to a temp file (removed after the test) and wrap them as an upload. */
function photoUpload(string $bytes, string $name = 'photo.jpg'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'l3k');
    file_put_contents($path, $bytes);
    tempPhotoFiles(add: $path);

    return new UploadedFile($path, $name, null, null, true);
}

/** A GD JPEG with an EXIF APP1 segment: Orientation plus a GPS block (latitude ref N, 3/8/20.4). */
function jpegWithExif(int $width, int $height, int $orientation = 1, bool $marker = false): UploadedFile
{
    $im = imagecreatetruecolor($width, $height);
    imagefill($im, 0, 0, imagecolorallocate($im, 40, 40, 200));
    if ($marker) {
        imagefilledrectangle($im, 0, 0, 149, 149, imagecolorallocate($im, 255, 0, 0));
    }
    ob_start();
    imagejpeg($im, null, 80);
    $jpeg = ob_get_clean();

    // IFD0 at 8 (2 entries, 30 bytes), GPS IFD at 38 (2 entries, 30 bytes), rational data at 68.
    $tiff = 'II'.pack('vV', 42, 8)
        .pack('v', 2)
        .pack('vvVv', 0x0112, 3, 1, $orientation).pack('v', 0)
        .pack('vvVV', 0x8825, 4, 1, 38)
        .pack('V', 0)
        .pack('v', 2)
        .pack('vvV', 0x0001, 2, 2)."N\0\0\0"
        .pack('vvVV', 0x0002, 5, 3, 68)
        .pack('V', 0)
        .pack('VVVVVV', 3, 1, 8, 1, 2040, 100);
    $app1 = "Exif\0\0".$tiff;
    $segment = "\xFF\xE1".pack('n', strlen($app1) + 2).$app1;

    $bytes = substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
    $exif = exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
    expect($exif['GPSLatitudeRef'])->toBe('N')->and($exif['Orientation'])->toBe($orientation);

    return photoUpload($bytes);
}

function plainImage(int $width, int $height, string $type = 'jpeg'): UploadedFile
{
    $im = imagecreatetruecolor($width, $height);
    ob_start();
    $type === 'png' ? imagepng($im) : imagejpeg($im);

    return photoUpload(ob_get_clean(), 'photo.'.$type);
}

function decryptStored(string $path): string
{
    return Crypt::decryptString(Storage::disk('local')->get($path));
}

function photoUser(array $attrs = []): User
{
    return User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur'] + $attrs);
}

function postPhoto(User $user, UploadedFile $file, string $on = '2026-12-25', string $pose = 'front')
{
    return test()->actingAs($user)->post(route('weight.photos.store'), ['taken_on' => $on, 'pose' => $pose, 'photo' => $file]);
}

it('stores a photo privately, re-encoded and without EXIF', function () {
    $user = photoUser();

    postPhoto($user, jpegWithExif(2400, 3000))->assertRedirect();

    $row = $user->progressPhotos()->sole();
    expect($row->width)->toBe(1280)->and($row->height)->toBe(1600)
        ->and($row->path)->toMatch('#^users/'.$user->id.'/progress/[0-9a-f-]{36}\.enc$#')
        ->and(str_starts_with(Storage::disk('local')->get($row->path), "\xFF\xD8"))->toBeFalse();

    $full = decryptStored($row->path);
    $thumb = decryptStored($row->thumb_path);
    expect(array_slice(getimagesizefromstring($full), 0, 2))->toBe([1280, 1600])
        ->and(array_slice(getimagesizefromstring($thumb), 0, 2))->toBe([320, 400])
        ->and(exif_read_data('data://image/jpeg;base64,'.base64_encode($full)))->not->toHaveKey('GPSLatitude');
});

it('turns a sideways photo upright', function () {
    $user = photoUser();

    postPhoto($user, jpegWithExif(800, 1000, 6))->assertRedirect();

    $row = $user->progressPhotos()->sole();
    expect($row->width)->toBe(1000)->and($row->height)->toBe(800);
});

it('refuses files that are not real images', function () {
    $user = photoUser();

    postPhoto($user, photoUpload('just some text', 'x.jpg'))->assertSessionHasErrors('photo');

    // A valid PNG header (so the type and size checks pass) whose pixel data is garbage.
    $png = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNCCCCC', 400, 400, 8, 2, 0, 0, 0).pack('N', 0)
        .pack('N', 64).'IDAT'.random_bytes(64).pack('N', 0);
    postPhoto($user, photoUpload($png, 'x.png'))
        ->assertSessionHasErrors(['photo' => 'This photo could not be read. Try another one.']);

    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and($user->progressPhotos()->count())->toBe(0);
});

it('refuses images too large to decode safely', function () {
    $user = photoUser();

    postPhoto($user, plainImage(4097, 300, 'png'))->assertSessionHasErrors('photo');
    postPhoto($user, plainImage(200, 400))->assertSessionHasErrors('photo');
    postPhoto($user, photoUpload(str_repeat("\0", 6 * 1024 * 1024), 'big.jpg'))->assertSessionHasErrors('photo');

    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('refuses a future date and an unknown pose', function () {
    $user = photoUser();

    postPhoto($user, plainImage(400, 400), '2026-12-26')->assertSessionHasErrors('taken_on');
    postPhoto($user, plainImage(400, 400), '2026-12-25', 'top')->assertSessionHasErrors('pose');
});

it('words the future date and image size refusals plainly', function () {
    $user = photoUser();

    postPhoto($user, plainImage(400, 400), '2026-12-26')->assertSessionHasErrors(['taken_on' => "The date can't be in the future."]);
    postPhoto($user, plainImage(200, 400))->assertSessionHasErrors(['photo' => 'This photo is too small or too large. Use one between 300 and 4,096 px on each side.']);

    app()->setLocale('ms');
    postPhoto($user, plainImage(400, 400), '2026-12-26')->assertSessionHasErrors(['taken_on' => 'Tarikh tidak boleh pada masa hadapan.']);
    postPhoto($user, plainImage(200, 400))->assertSessionHasErrors(['photo' => 'Gambar ini terlalu kecil atau terlalu besar. Gunakan gambar antara 300 dan 4,096 px pada setiap sisi.']);
});

it('replaces a retake and removes the old files', function () {
    $user = photoUser();

    postPhoto($user, plainImage(400, 400))->assertRedirect();
    $first = $user->progressPhotos()->sole();
    [$oldPath, $oldThumb] = [$first->path, $first->thumb_path];

    postPhoto($user, plainImage(500, 500))->assertRedirect();
    $row = $user->progressPhotos()->sole();

    Storage::disk('local')->assertMissing($oldPath);
    Storage::disk('local')->assertMissing($oldThumb);
    Storage::disk('local')->assertExists($row->path);
    Storage::disk('local')->assertExists($row->thumb_path);
    expect($row->width)->toBe(500)->and(Storage::disk('local')->allFiles("users/{$user->id}/progress"))->toHaveCount(2);
});

it('changes the photo version on a retake so the old image is not reused', function () {
    $user = photoUser();
    $version = function () use ($user) {
        $seen = null;
        $this->actingAs($user)->get(route('weight.photos.index'))
            ->assertInertia(function (Assert $page) use (&$seen) {
                $seen = $page->toArray()['props']['photos'][0]['version'];
            });

        return $seen;
    };

    postPhoto($user, plainImage(400, 400))->assertRedirect();
    $before = $version();
    $this->travelTo('2026-12-25 04:00:05');
    postPhoto($user, plainImage(500, 500))->assertRedirect();

    expect($version())->toBeGreaterThan($before);
});

it('serves the image with an extra version parameter', function () {
    $user = photoUser();
    postPhoto($user, plainImage(400, 400))->assertRedirect();
    $id = $user->progressPhotos()->sole()->id;

    $this->actingAs($user)->get(route('weight.photos.image', ['photo' => $id, 'size' => 'full', 'v' => 123]))->assertOk();
    $this->actingAs($user)->get(route('weight.photos.image', ['photo' => $id, 'size' => 'huge', 'v' => 123]))->assertNotFound();
});

it('removes new files when the save fails', function () {
    $user = photoUser();
    ProgressPhoto::creating(fn () => throw new RuntimeException('boom'));

    postPhoto($user, plainImage(400, 400))->assertStatus(500);

    expect(Storage::disk('local')->allFiles("users/{$user->id}/progress"))->toBe([]);
});

it('serves a photo only to its owner', function () {
    $user = photoUser();
    postPhoto($user, jpegWithExif(2400, 3000))->assertRedirect();
    $row = $user->progressPhotos()->sole();

    $res = $this->actingAs($user)->get(route('weight.photos.image', $row))->assertOk();
    expect(str_starts_with($res->getContent(), "\xFF\xD8"))->toBeTrue();
    $res->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'")
        ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
    expect($res->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($res->headers->get('Content-Disposition'))->toContain('inline');

    $full = $this->actingAs($user)->get(route('weight.photos.image', [$row, 'size' => 'full']))->assertOk();
    expect(array_slice(getimagesizefromstring($full->getContent()), 0, 2))->toBe([1280, 1600]);

    $this->actingAs($user)->get(route('weight.photos.image', [$row, 'size' => 'huge']))->assertNotFound();
    $this->actingAs(photoUser())->get(route('weight.photos.image', $row))->assertNotFound();
    auth()->logout();
    $this->get(route('weight.photos.image', $row))->assertRedirect(route('login'));
});

it('answers 404 when the file is missing', function () {
    $user = photoUser();
    postPhoto($user, plainImage(400, 400))->assertRedirect();
    $row = $user->progressPhotos()->sole();
    Storage::disk('local')->delete($row->thumb_path);

    $this->actingAs($user)->get(route('weight.photos.image', $row))->assertNotFound();
});

it('still serves photos after the app key is rotated', function () {
    $oldKey = 'base64:'.base64_encode(random_bytes(32));
    config(['app.key' => $oldKey, 'app.previous_keys' => []]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstances();

    $user = photoUser();
    postPhoto($user, plainImage(400, 400))->assertRedirect();
    $row = $user->progressPhotos()->sole();

    config(['app.previous_keys' => [$oldKey], 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstances();

    $res = $this->actingAs($user)->get(route('weight.photos.image', $row))->assertOk();
    $res->assertHeader('Content-Type', 'image/jpeg');
    expect(str_starts_with($res->getContent(), "\xFF\xD8"))->toBeTrue();
});

it('deletes one photo and its files', function () {
    $user = photoUser();
    postPhoto($user, plainImage(400, 400))->assertRedirect();
    $row = $user->progressPhotos()->sole();
    $other = photoUser();
    postPhoto($other, plainImage(400, 400))->assertRedirect();
    $theirs = $other->progressPhotos()->sole();

    $this->actingAs($user)->delete(route('weight.photos.destroy', $theirs))->assertNotFound();
    $this->actingAs($user)->delete(route('weight.photos.destroy', $row))->assertRedirect();

    expect($user->progressPhotos()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles("users/{$user->id}/progress"))->toBe([]);
    Storage::disk('local')->assertExists($theirs->path);
});

it('deletes all photos with the password', function () {
    $user = photoUser();
    postPhoto($user, plainImage(400, 400))->assertRedirect();
    postPhoto($user, plainImage(400, 400), '2026-12-24', 'side')->assertRedirect();
    $other = photoUser();
    postPhoto($other, plainImage(400, 400))->assertRedirect();
    $theirs = $other->progressPhotos()->sole();

    $this->actingAs($user)->delete(route('weight.photos.destroy-all'), ['password' => 'wrong'])
        ->assertSessionHasErrors('password');
    expect($user->progressPhotos()->count())->toBe(2)
        ->and(Storage::disk('local')->allFiles("users/{$user->id}/progress"))->toHaveCount(4);

    $this->actingAs($user)->delete(route('weight.photos.destroy-all'), ['password' => 'password'])->assertRedirect();
    expect($user->progressPhotos()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles("users/{$user->id}/progress"))->toBe([]);
    Storage::disk('local')->assertExists($theirs->path);
    Storage::disk('local')->assertExists($theirs->thumb_path);
});

it('deletes every progress file with the account', function () {
    $user = photoUser();
    postPhoto($user, plainImage(400, 400))->assertRedirect();
    expect(Storage::disk('local')->allFiles("users/{$user->id}/progress"))->toHaveCount(2);

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

    expect(Storage::disk('local')->allFiles("users/{$user->id}/progress"))->toBe([]);
});

it('saves the hide setting', function () {
    $user = photoUser();
    expect($user->fresh()->hide_progress_photos)->toBeTrue();

    $this->actingAs($user)->patch(route('weight.photos.privacy'), ['hide_progress_photos' => false])->assertRedirect();
    expect($user->fresh()->hide_progress_photos)->toBeFalse();

    $this->actingAs($user)->patch(route('weight.photos.privacy'), ['hide_progress_photos' => 'x'])
        ->assertSessionHasErrors('hide_progress_photos');
});

it('never sends file paths to the page', function () {
    $user = photoUser();
    postPhoto($user, plainImage(400, 400))->assertRedirect();

    $res = $this->actingAs($user)->get(route('weight.photos.index'))
        ->assertInertia(fn (Assert $page) => $page->component('weight/Photos')
            ->has('photos', 1, fn (Assert $p) => $p->hasAll(['id', 'takenOn', 'pose', 'width', 'height', 'weightKg', 'waistCm', 'version']))
            ->where('hidePhotos', true));

    expect($res->getContent())->not->toContain('users/')->not->toContain('.enc');
});

it('shows the weight and waist nearest each photo', function () {
    $user = photoUser();
    postPhoto($user, plainImage(400, 400), '2026-11-03')->assertRedirect();
    $user->weightEntries()->create(['measured_on' => '2026-11-02', 'weight_kg' => 82.4]);
    $user->weightEntries()->create(['measured_on' => '2026-11-06', 'weight_kg' => 81.9]);
    $user->bodyMeasurements()->create(['measured_on' => '2026-11-07', 'waist_cm' => 87.0]);

    $this->actingAs($user)->get(route('weight.photos.index'))
        ->assertInertia(fn (Assert $page) => $page->where('photos.0.weightKg', 82.4)->where('photos.0.waistCm', null));

    $user->weightEntries()->create(['measured_on' => '2026-11-04', 'weight_kg' => 82.0]);

    $this->actingAs($user)->get(route('weight.photos.index'))
        ->assertInertia(fn (Assert $page) => $page->where('photos.0.weightKg', 82.4));
});

it('keeps photo routes behind web, auth and verified', function () {
    foreach (['index', 'store', 'destroy-all', 'privacy', 'image', 'destroy'] as $name) {
        expect(Route::getRoutes()->getByName("weight.photos.$name")->gatherMiddleware())
            ->toContain('web', 'auth', 'verified');
    }
});

/** Whether the pixel at x, y of an image is mostly red. */
function isRedAt(string $jpeg, int $x, int $y): bool
{
    $rgb = imagecolorat(imagecreatefromstring($jpeg), $x, $y);

    return (($rgb >> 16) & 255) > 180 && ($rgb & 255) < 100;
}

it('puts the corner marker where each orientation says', function () {
    $user = photoUser();

    // Raw top-left: a quarter turn clockwise (6) lands it top-right, counter-clockwise (8) bottom-left.
    postPhoto($user, jpegWithExif(800, 1000, 6, true), '2026-12-25')->assertRedirect();
    postPhoto($user, jpegWithExif(800, 1000, 8, true), '2026-12-25', 'side')->assertRedirect();

    $six = decryptStored($user->progressPhotos()->where('pose', 'front')->sole()->path);
    expect(isRedAt($six, 950, 50))->toBeTrue()->and(isRedAt($six, 50, 50))->toBeFalse()->and(isRedAt($six, 50, 750))->toBeFalse();

    $eight = decryptStored($user->progressPhotos()->where('pose', 'side')->sole()->path);
    expect(isRedAt($eight, 50, 750))->toBeTrue()->and(isRedAt($eight, 50, 50))->toBeFalse()->and(isRedAt($eight, 950, 50))->toBeFalse();
});

it('looks the row up under a lock and retries once when a competing upload wins the create', function () {
    $user = photoUser();
    $queries = [];
    DB::listen(function ($q) use (&$queries) {
        $queries[] = $q->sql;
    });
    $fired = false;
    // A real competing upload: the first create finds the row already inserted, so Postgres raises 23505 and
    // aborts the transaction. Retrying inside the closure would then fail with "transaction is aborted".
    ProgressPhoto::creating(function () use (&$fired, $user) {
        if (! $fired) {
            $fired = true;
            DB::table('progress_photos')->insert([
                'user_id' => $user->id,
                'taken_on' => '2026-12-25',
                'pose' => 'front',
                'path' => 'users/'.$user->id.'/progress/rival.enc',
                'thumb_path' => 'users/'.$user->id.'/progress/rival-thumb.enc',
                'width' => 10,
                'height' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    });

    postPhoto($user, plainImage(400, 400))->assertRedirect();

    $row = $user->progressPhotos()->sole();
    expect(Storage::disk('local')->allFiles())->toEqualCanonicalizing([$row->path, $row->thumb_path])
        ->and(collect($queries)->contains(fn ($q) => str_contains($q, 'for update')))->toBeTrue();
});

it('keeps the old photo and removes the new files when a retake fails', function () {
    $user = photoUser();
    postPhoto($user, plainImage(400, 400))->assertRedirect();
    $old = $user->progressPhotos()->sole();
    ProgressPhoto::updating(fn () => throw new RuntimeException('boom'));

    postPhoto($user, plainImage(500, 500))->assertStatus(500);

    expect(Storage::disk('local')->allFiles())->toEqualCanonicalizing([$old->path, $old->thumb_path])
        ->and(strlen(decryptStored($old->path)))->toBeGreaterThan(0)
        ->and($user->progressPhotos()->sole()->width)->toBe(400);
});

it('keeps the old photo when the disk refuses a write without throwing', function () {
    $user = photoUser();
    postPhoto($user, plainImage(400, 400))->assertRedirect();
    $old = $user->progressPhotos()->sole();
    $real = Storage::disk('local');

    // The local disk has throw=false: a full disk makes put() return false. The second file fails here.
    $disk = Mockery::mock($real)->makePartial();
    $calls = 0;
    $disk->shouldReceive('put')->andReturnUsing(function (...$args) use ($real, &$calls) {
        return ++$calls === 2 ? false : $real->put(...$args);
    });
    Storage::set('local', $disk);

    postPhoto($user, plainImage(500, 500))->assertStatus(500);

    expect($calls)->toBe(2)
        ->and($real->allFiles())->toEqualCanonicalizing([$old->path, $old->thumb_path])
        ->and(strlen(decryptStored($old->path)))->toBeGreaterThan(0)
        ->and($user->progressPhotos()->sole()->width)->toBe(400);
});

it('never lets a file path reach the exception log when the save fails', function () {
    $user = photoUser();
    ProgressPhoto::creating(fn ($photo) => throw new QueryException('pgsql', 'insert into progress_photos', [$photo->path], new Exception('db down')));
    $this->withoutExceptionHandling();

    try {
        postPhoto($user, plainImage(400, 400));
        $thrown = null;
    } catch (Throwable $e) {
        $thrown = $e;
    }

    expect($thrown)->not->toBeNull()
        ->and($thrown->getMessage())->not->toContain('progress/')
        ->and($thrown->getPrevious())->toBeNull()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('logs, without paths, when files cannot be deleted', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('delete')->andReturn(false);
    $disk->shouldReceive('deleteDirectory')->andReturn(false);
    Storage::set('local', $disk);
    $logged = [];
    Log::shouldReceive('warning')->twice()->andReturnUsing(function ($message, $context = []) use (&$logged) {
        $logged[] = $message.json_encode($context);
    });

    $store = app(ProgressPhotoStore::class);
    $store->delete('users/7/progress/a.enc', 'users/7/progress/b.enc');
    $store->deleteAllFor(7);

    expect($logged)->toHaveCount(2)->and(implode(' ', $logged))->not->toContain('progress/');
});
