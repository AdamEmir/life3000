<?php

use App\Models\User;
use App\Modules\Llm\Clients\FakeLlmClient;
use App\Modules\Llm\Clients\LlmClient;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Reminders\Models\SentReminder;
use App\Modules\Reminders\Services\ReminderDispatcher;
use App\Modules\Vehicles\Models\ServiceType;
use App\Modules\Vehicles\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\PushSubscription;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * A catalogue service type by its key (e.g. engine_oil).
 */
function catalogueType(string $key): ServiceType
{
    return ServiceType::catalogue()->where('key', $key)->firstOrFail();
}

/**
 * A car of the user that tracks engine oil every 10,000 km / 6 months, with a reading and, optionally, an engine-oil
 * service.
 *
 * @param  array{0: string, 1: int}|null  $lastOil  [date, km] of the last engine-oil service
 */
function carWithOil(User $user, string $readOn, int $km, ?array $lastOil = null, string $name = 'Myvi'): Vehicle
{
    $vehicle = Vehicle::factory()->for($user)->create(['name' => $name]);
    $oil = catalogueType('engine_oil');
    $vehicle->schedules()->create(['service_type_id' => $oil->id, 'interval_km' => 10000, 'interval_months' => 6]);
    $vehicle->odometerReadings()->create(['read_on' => $readOn, 'km' => $km]);

    if ($lastOil !== null) {
        $vehicle->serviceRecords()->create(['serviced_on' => $lastOil[0], 'odometer_km' => $lastOil[1]])
            ->items()->create(['service_type_id' => $oil->id]);
    }

    return $vehicle;
}

/**
 * A meal of the user on a day, with foods as [name, kcal, protein, carbs, fat, extras] (macros default to 0, quantity 1;
 * extras is an optional array of sugar_g, added_sugar_g, fibre_g, sodium_mg).
 *
 * @param  list<array{0: string, 1: int, 2?: float, 3?: float, 4?: float, 5?: array{sugar_g?: float, added_sugar_g?: float, fibre_g?: float, sodium_mg?: int}}>  $foods
 */
function logMeal(User $user, string $on, MealType $type, array $foods): Meal
{
    $meal = $user->meals()->create([
        'eaten_on' => $on,
        'meal_type' => $type,
        'client_key' => fake()->uuid(),
    ]);

    foreach ($foods as $food) {
        $meal->items()->create([
            'name' => $food[0],
            'quantity' => 1,
            'kcal' => $food[1],
            'protein_g' => $food[2] ?? 0,
            'carbs_g' => $food[3] ?? 0,
            'fat_g' => $food[4] ?? 0,
            ...($food[5] ?? []),
        ]);
    }

    return $meal;
}

/**
 * One 500 kcal breakfast on each of the first $days days of the week starting on $monday (Y-m-d).
 */
function weekOfLogs(User $user, string $monday, int $days = 3): void
{
    $start = CarbonImmutable::parse($monday);

    for ($i = 0; $i < $days; $i++) {
        logMeal($user, $start->addDays($i)->toDateString(), MealType::Breakfast, [['Breakfast', 500]]);
    }
}

/**
 * Replace the LLM client with a fresh fake (queue answers with respondWith() / failWith()) and return it.
 */
function fakeLlm(): FakeLlmClient
{
    $fake = new FakeLlmClient;
    app()->instance(LlmClient::class, $fake);

    return $fake;
}

/**
 * A finished AI estimate draft of the user, started now.
 *
 * @param  array<string, mixed>  $result
 */
function readyDraft(User $user, LlmTask $task, array $result, ?string $photoPath = null): LlmDraft
{
    return LlmDraft::factory()->for($user)->create([
        'task' => $task,
        'status' => LlmDraftStatus::Ready,
        'input_text' => $task === LlmTask::MealText ? '2 roti canai' : null,
        'photo_path' => $photoPath,
        'result' => $result,
        'started_at' => now(),
    ]);
}

/**
 * Base64url without padding, the encoding web push uses for keys.
 */
function base64Url(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

/**
 * Give the app a valid (throwaway) VAPID key pair so push messages can be signed. Never a real key.
 */
function fakeVapid(): void
{
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $ec = openssl_pkey_get_details($key)['ec'];

    config([
        'webpush.vapid.subject' => 'mailto:tests@example.test',
        'webpush.vapid.public_key' => base64Url("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
        'webpush.vapid.private_key' => base64Url(str_pad($ec['d'], 32, "\0", STR_PAD_LEFT)),
    ]);
}

/**
 * A registered push device of the user, with a real P-256 public key and auth secret so encryption works.
 */
function pushDevice(User $user, ?string $endpoint = null): PushSubscription
{
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $ec = openssl_pkey_get_details($key)['ec'];

    return $user->updatePushSubscription(
        $endpoint ?? 'https://fcm.googleapis.com/fcm/send/'.Str::random(24),
        // openssl drops leading zero bytes, so pad each coordinate back to 32 bytes.
        base64Url("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
        base64Url(random_bytes(16)),
        'aes128gcm',
    );
}

/**
 * A session that has just confirmed the password. Uses the test clock (now()), which RequirePassword compares against,
 * so it stays valid after travelTo(); call it after travelling, not before.
 *
 * @return array<string, int>
 */
function confirmedSession(): array
{
    return ['auth.password_confirmed_at' => now()->getTimestamp()];
}

/**
 * Run the dispatcher at the (travelled) current time.
 */
function dispatchReminders(): int
{
    return app(ReminderDispatcher::class)->run(CarbonImmutable::now());
}

/**
 * The send-once log as [user_id, type, subject, due_key] rows, oldest first.
 *
 * @return list<array{0: int, 1: string, 2: string, 3: string}>
 */
function sentLog(): array
{
    return SentReminder::query()->orderBy('id')->get()
        ->map(fn (SentReminder $row) => [$row->user_id, $row->type, $row->subject, $row->due_key])
        ->all();
}
