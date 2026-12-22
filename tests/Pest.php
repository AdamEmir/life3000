<?php

use App\Models\User;
use App\Modules\Llm\Clients\FakeLlmClient;
use App\Modules\Llm\Clients\LlmClient;
use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Nutrition\Enums\MealType;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Vehicles\Models\ServiceType;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
 * A meal of the user on a day, with foods as [name, kcal, protein, carbs, fat] (macros default to 0, quantity 1).
 *
 * @param  list<array{0: string, 1: int, 2?: float, 3?: float, 4?: float}>  $foods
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
        ]);
    }

    return $meal;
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
