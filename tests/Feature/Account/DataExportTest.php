<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Nutrition\Models\MealItem;
use App\Modules\Nutrition\Models\SavedFood;
use App\Modules\Profile\Models\Profile;
use App\Modules\Reminders\Models\ReminderPreference;
use App\Modules\Vehicles\Models\OdometerReading;
use App\Modules\Vehicles\Models\ServiceRecord;
use App\Modules\Vehicles\Models\ServiceType;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\Water\Models\WaterLog;
use App\Modules\Weight\Models\BodyMeasurement;
use App\Modules\Weight\Models\ProgressPhoto;
use App\Modules\Weight\Models\WeightEntry;
use Illuminate\Support\Facades\DB;

const EXPORT_FILES = [
    'meals.csv', 'my-foods.csv', 'weight.csv', 'body-measurements.csv', 'body-profile.csv', 'cars.csv',
    'odometer.csv', 'services.csv', 'service-schedules.csv', 'reminders.csv', 'water.csv',
];

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-01-01 12:00:00');
});

/** Download as a confirmed session and read the ZIP into [name => contents]; the file is read before it is deleted. */
function exportFiles(User $user): array
{
    $files = [];
    $response = test()->actingAs($user)
        ->withSession(confirmedSession())
        ->get(route('account.data.export'));
    $response->assertOk();

    $path = $response->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    $zip->open($path);

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }

    $zip->close();
    unlink($path);

    return $files;
}

function mealWith(User $user, string $name, int $kcal = 400, array $meal = []): Meal
{
    $m = Meal::factory()->for($user)->create($meal);
    MealItem::factory()->for($m)->create(['name' => $name, 'kcal' => $kcal]);

    return $m;
}

it('asks for the password first', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('account.data.export'))
        ->assertRedirect(route('password.confirm'));
});

it('downloads a ZIP with every file', function () {
    $user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    mealWith($user, 'Roti canai', 301);
    SavedFood::factory()->for($user)->create(['name' => 'Teh tarik']);
    WeightEntry::factory()->for($user)->create();
    Profile::factory()->for($user)->create();
    $car = Vehicle::factory()->for($user)->create(['name' => 'Myvi']);
    OdometerReading::factory()->for($car)->create();
    $type = ServiceType::factory()->create(['user_id' => $user->id, 'name' => 'Oil change']);
    $record = ServiceRecord::factory()->for($car)->create(['workshop' => 'Ah Seng']);
    $record->items()->create(['service_type_id' => $type->id, 'cost' => 120]);
    $car->schedules()->create(['service_type_id' => $type->id, 'interval_km' => 10000, 'interval_months' => 6]);
    ReminderPreference::factory()->for($user)->create();

    $response = $this->actingAs($user)
        ->withSession(confirmedSession())
        ->get(route('account.data.export'));

    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('life3000-export-2026-01-01.zip');

    $zip = new ZipArchive;
    $zip->open($path = $response->baseResponse->getFile()->getPathname());
    $names = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
    $meals = $zip->getFromName('meals.csv');
    $services = $zip->getFromName('services.csv');
    $zip->close();
    unlink($path);

    expect($names)->toEqualCanonicalizing(EXPORT_FILES)
        ->and($meals)->toContain('Roti canai')->toContain(',301,')
        ->and($services)->toContain('Oil change')->toContain('Ah Seng')->toContain('Myvi');
});

it('exports an empty account', function () {
    $files = exportFiles(User::factory()->create());

    expect(array_keys($files))->toEqualCanonicalizing(EXPORT_FILES);

    foreach ($files as $name => $csv) {
        expect(count(array_filter(explode("\n", $csv))))->toBe(1, $name);
    }
});

it('neutralises formula-like text', function () {
    $user = User::factory()->create();
    mealWith($user, '=HYPERLINK("http://x","click")', -0);
    mealWith($user, '-5 kg', -7);

    $csv = exportFiles($user)['meals.csv'];

    expect($csv)->toContain('"\'=HYPERLINK(""http://x"",""click"")"')
        ->and($csv)->toContain("'-5 kg")
        ->and($csv)->not->toContain(",'-7")
        ->and($csv)->toContain(',-7,');
});

it('writes UTF-8 with a BOM', function () {
    $user = User::factory()->create();
    mealWith($user, 'Nasi lemak 🌶️ pedas');

    $csv = exportFiles($user)['meals.csv'];

    expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($csv)->toContain('Nasi lemak 🌶️ pedas');
});

it("never exports another user's data or secrets", function () {
    $user = User::factory()->create(['two_factor_secret' => 'SECRET-2FA-VALUE']);
    $other = User::factory()->create();
    mealWith($other, 'Other persons burger');
    mealWith($user, 'Mine', 100, ['photo_path' => 'photos/secret-photo.jpg', 'client_key' => '11111111-2222-3333-4444-555555555555']);
    DB::table('push_subscriptions')->insert([
        'subscribable_type' => User::class, 'subscribable_id' => $user->id,
        'endpoint' => 'https://push.example.test/endpoint-xyz', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $car = Vehicle::factory()->for($user)->create();
    ServiceRecord::factory()->for($car)->create(['receipt_path' => 'receipts/receipt-secret.jpg']);

    $all = implode("\n", exportFiles($user));

    expect($all)->toContain('Mine')
        ->and($all)->not->toContain('Other persons burger')
        ->and($all)->not->toContain($user->password)
        ->and($all)->not->toContain('SECRET-2FA-VALUE')
        ->and($all)->not->toContain('endpoint-xyz')
        ->and($all)->not->toContain('secret-photo')
        ->and($all)->not->toContain('receipt-secret')
        ->and($all)->not->toContain('11111111-2222');
});

it("uses the user's time zone", function () {
    $user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    $meal = mealWith($user, 'Late supper');
    $meal->forceFill(['created_at' => '2025-12-31 17:30:00'])->save();

    expect(exportFiles($user)['meals.csv'])->toContain('2026-01-01 01:30:00');
});

it('shows the Your data page', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(confirmedSession())
        ->get(route('account.data.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('settings/Data'));
});

it('is throttled', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(confirmedSession());

    for ($i = 0; $i < 6; $i++) {
        $response = $this->get(route('account.data.export'))->assertOk();
        unlink($response->baseResponse->getFile()->getPathname());
    }

    $this->get(route('account.data.export'))->assertStatus(429);
});

it('asks for the password before showing the page, and shows it once confirmed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('account.data.edit'))->assertRedirect(route('password.confirm'));
    $this->actingAs($user)->withSession(confirmedSession())
        ->get(route('account.data.edit'))->assertOk();
});

it('sends Inertia requests to a full browser load of the download', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(confirmedSession())
        ->get(route('account.data.export'), ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('account.data.export'));
});

it('links files to cars by id even when two cars share a name', function () {
    $user = User::factory()->create();
    $a = Vehicle::factory()->for($user)->create(['name' => 'Myvi']);
    $b = Vehicle::factory()->for($user)->create(['name' => 'Myvi']);
    OdometerReading::factory()->for($b)->create(['km' => 4242]);
    $type = ServiceType::factory()->create(['user_id' => $user->id]);
    $a->schedules()->create(['service_type_id' => $type->id, 'interval_km' => 5000, 'interval_months' => 6]);
    $record = ServiceRecord::factory()->for($a)->create();
    $record->items()->create(['service_type_id' => $type->id, 'cost' => 10]);

    $files = exportFiles($user);
    $rows = fn (string $f) => array_map('str_getcsv', array_filter(explode("\n", ltrim($files[$f], "\xEF\xBB\xBF"))));

    expect($rows('cars.csv')[0][0])->toBe('id')
        ->and(array_column(array_slice($rows('cars.csv'), 1), 0))->toEqualCanonicalizing([(string) $a->id, (string) $b->id])
        ->and($rows('odometer.csv')[0][0])->toBe('car_id')
        ->and($rows('odometer.csv')[1][0])->toBe((string) $b->id)
        ->and($rows('services.csv')[0])->toContain('car_id')
        ->and($rows('service-schedules.csv')[0][0])->toBe('car_id')
        ->and($rows('service-schedules.csv')[1][0])->toBe((string) $a->id);
});

it('does not leak another user\'s cars, weight, foods or services', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $car = Vehicle::factory()->for($other)->create(['name' => 'Other car']);
    ServiceRecord::factory()->for($car)->create(['workshop' => 'Other workshop']);
    WeightEntry::factory()->for($other)->create(['note' => 'Other note']);
    BodyMeasurement::factory()->for($other)->create(['note' => 'Other tape note']);
    SavedFood::factory()->for($other)->create(['name' => 'Other food']);

    $all = implode("\n", exportFiles($user));

    expect($all)->not->toContain('Other car')->not->toContain('Other workshop')
        ->not->toContain('Other note')->not->toContain('Other food')->not->toContain('Other tape note');
});

it('exports the extra nutrients of my foods', function () {
    $user = User::factory()->create();
    SavedFood::factory()->for($user)->create(['name' => 'Teh tarik', 'sodium_mg' => 1200]);

    $csv = exportFiles($user)['my-foods.csv'];

    expect($csv)->toContain('fat_g,sugar_g,added_sugar_g,fibre_g,sodium_mg,created_at')->toContain('1200');
});

it('is never stored by a cache', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(confirmedSession())
        ->get(route('account.data.export'));

    $response->assertOk();
    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('private')
        ->not->toContain('public');
});

it('exports the road tax date', function () {
    $user = User::factory()->create();
    Vehicle::factory()->for($user)->create(['plate' => 'WXY 1234', 'road_tax_expires_on' => '2027-03-14']);

    $files = exportFiles($user);
    $rows = array_map('str_getcsv', array_filter(explode("\n", ltrim($files['cars.csv'], "\xEF\xBB\xBF"))));

    expect($rows[0])->toBe(['id', 'name', 'make', 'model', 'year', 'plate', 'road_tax_expires_on'])
        ->and($rows[1][6])->toBe('2027-03-14');
});

it('exports water', function () {
    $user = User::factory()->create();
    Profile::factory()->for($user)->create(['water_goal_ml' => 3000]);
    WaterLog::factory()->for($user)->count(2)->create(['drunk_on' => '2026-01-01']);
    WaterLog::factory()->count(3)->create();

    $files = exportFiles($user);
    $lines = array_values(array_filter(explode("\n", trim($files['water.csv']))));

    expect($lines)->toHaveCount(3)
        ->and($lines[0])->toContain('drunk_on')
        ->and($lines[1])->toContain('250')
        ->and(strtok($files['body-profile.csv'], "\n"))->toContain('water_goal_ml');
});

it('exports body measurements', function () {
    $user = User::factory()->create();
    BodyMeasurement::factory()->for($user)->create(['measured_on' => '2026-12-20', 'waist_cm' => 84.5, 'note' => 'After run']);

    $lines = explode("\n", trim(exportFiles($user)['body-measurements.csv']));

    expect(ltrim($lines[0], "\xEF\xBB\xBF"))->toBe('measured_on,waist_cm,hip_cm,chest_cm,arm_cm,neck_cm,thigh_cm,note')
        ->and($lines[1])->toStartWith('2026-12-20,84.5,,,,,,')
        ->and($lines[1])->toContain('After run');
});

it('never exports progress photos', function () {
    $user = User::factory()->create();
    ProgressPhoto::factory()->for($user)->create();

    $files = exportFiles($user);

    foreach (array_keys($files) as $name) {
        expect($name)->not->toContain('photo');
    }
    foreach ($files as $csv) {
        expect($csv)->not->toContain('progress')->not->toContain('.enc');
    }
});
