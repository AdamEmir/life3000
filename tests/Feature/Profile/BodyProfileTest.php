<?php

use App\Models\User;
use App\Modules\Profile\Data\BodyStats;
use App\Modules\Profile\Enums\ActivityLevel;
use App\Modules\Profile\Enums\Goal;
use App\Modules\Profile\Enums\Sex;
use App\Modules\Profile\Models\Profile;
use App\Modules\Profile\Services\TargetCalculator;
use App\Modules\Weight\Models\WeightEntry;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-21 08:00:00');
});

function bodyPayload(array $overrides = []): array
{
    return array_merge([
        'height_cm' => 175,
        'sex' => 'male',
        'birth_date' => '1996-06-15',
        'activity_level' => 'moderate',
        'goal' => 'maintain',
        'goal_weight_kg' => null,
        'current_weight_kg' => null,
        'target_kcal' => null,
        'target_protein_g' => null,
        'target_carbs_g' => null,
        'target_fat_g' => null,
    ], $overrides);
}

function expectedTargets(float $kg): array
{
    $t = (new TargetCalculator)->calculate(new BodyStats(Sex::Male, 175, 30, $kg, ActivityLevel::Moderate, Goal::Maintain));

    return [$t->kcal, $t->proteinG, $t->carbsG, $t->fatG];
}

it('shows the form', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('profile.body.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/Body')->where('profile', null));
});

it('sends the saved profile and latest weight as camelCase props', function () {
    $user = User::factory()->create();
    Profile::factory()->for($user)->create([
        'height_cm' => 175, 'sex' => 'male', 'birth_date' => '1996-06-15', 'activity_level' => 'very_active',
        'goal' => 'lose', 'goal_weight_kg' => 72.5,
        'target_kcal' => 2100, 'target_protein_g' => 140, 'target_carbs_g' => 230, 'target_fat_g' => 58,
    ]);
    WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-20', 'weight_kg' => 80.5]);

    $this->actingAs($user)->get(route('profile.body.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('profile', [
                'heightCm' => 175,
                'sex' => 'male',
                'birthDate' => '1996-06-15',
                'activityLevel' => 'very_active',
                'goal' => 'lose',
                'goalWeightKg' => 72.5,
                'targetKcal' => 2100,
                'targetProteinG' => 140,
                'targetCarbsG' => 230,
                'targetFatG' => 58,
                'waterGoalMl' => null,
            ])
            ->where('latestWeight', ['date' => '2026-12-20', 'weightKg' => 80.5]));
});

it('fills targets when left empty', function () {
    $user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);

    $this->actingAs($user)
        ->put(route('profile.body.update'), bodyPayload(['current_weight_kg' => '80']))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $p = $user->profile()->first();
    expect([$p->target_kcal, $p->target_protein_g, $p->target_carbs_g, $p->target_fat_g])->toBe(expectedTargets(80.0))
        ->and($user->weightEntries()->whereDate('measured_on', $user->today()->toDateString())->first()->weight_kg)->toBe('80.00');
});

it('accepts a decimal comma in weights', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('profile.body.update'), bodyPayload(['current_weight_kg' => '80,5', 'goal_weight_kg' => '75,5']))
        ->assertSessionHasNoErrors();

    expect($user->weightEntries()->first()->weight_kg)->toBe('80.50')
        ->and($user->profile()->first()->goal_weight_kg)->toBe('75.50');
});

it('keeps targets the user typed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('profile.body.update'), bodyPayload([
            'target_kcal' => 2000, 'target_protein_g' => 120, 'target_carbs_g' => 220, 'target_fat_g' => 60,
        ]))
        ->assertSessionHasNoErrors();

    $p = $user->profile()->first();
    expect([$p->target_kcal, $p->target_protein_g, $p->target_carbs_g, $p->target_fat_g])->toBe([2000, 120, 220, 60])
        ->and($user->weightEntries()->count())->toBe(0);
});

it('recalculates all four targets when one is empty', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('profile.body.update'), bodyPayload([
            'current_weight_kg' => 80, 'target_kcal' => 2000, 'target_protein_g' => 120, 'target_carbs_g' => 220,
        ]))
        ->assertSessionHasNoErrors();

    $p = $user->profile()->first();
    expect([$p->target_kcal, $p->target_protein_g, $p->target_carbs_g, $p->target_fat_g])->toBe(expectedTargets(80.0));
});

it('uses the latest weight when none is typed', function () {
    $user = User::factory()->create();
    WeightEntry::factory()->for($user)->create(['measured_on' => '2026-12-10', 'weight_kg' => 81.0]);

    $this->actingAs($user)->put(route('profile.body.update'), bodyPayload())->assertSessionHasNoErrors();

    $p = $user->profile()->first();
    expect([$p->target_kcal, $p->target_protein_g, $p->target_carbs_g, $p->target_fat_g])->toBe(expectedTargets(81.0))
        ->and($user->weightEntries()->count())->toBe(1);
});

it('needs a weight to calculate', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('profile.body.update'), bodyPayload())
        ->assertSessionHasErrors('current_weight_kg');

    expect($user->profile()->exists())->toBeFalse();
});

it('updates the existing profile instead of adding another', function () {
    $user = User::factory()->create();
    Profile::factory()->for($user)->create();

    $this->actingAs($user)->put(route('profile.body.update'), bodyPayload(['current_weight_kg' => 80, 'height_cm' => 180]))
        ->assertSessionHasNoErrors();

    expect(Profile::where('user_id', $user->id)->count())->toBe(1)
        ->and($user->profile()->first()->height_cm)->toBe(180);
});

it('validates body stats', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('profile.body.update'), bodyPayload(['height_cm' => 90, 'current_weight_kg' => 80]))
        ->assertSessionHasErrors('height_cm');
    $this->actingAs($user)->put(route('profile.body.update'), bodyPayload(['height_cm' => 260, 'current_weight_kg' => 80]))
        ->assertSessionHasErrors('height_cm');
    $this->actingAs($user)->put(route('profile.body.update'), bodyPayload(['birth_date' => '2014-01-01', 'current_weight_kg' => 80]))
        ->assertSessionHasErrors('birth_date');
    $this->actingAs($user)->put(route('profile.body.update'), bodyPayload(['goal_weight_kg' => 10, 'current_weight_kg' => 80]))
        ->assertSessionHasErrors('goal_weight_kg');

    expect($user->profile()->exists())->toBeFalse();
});

it('passes the goal weight to the weight chart', function () {
    $user = User::factory()->create();
    Profile::factory()->for($user)->create(['goal_weight_kg' => 72.5]);

    $this->actingAs($user)->get(route('weight.index'))
        ->assertInertia(fn (Assert $page) => $page->where('goalKg', 72.5));

    $other = User::factory()->create();
    $this->actingAs($other)->get(route('weight.index'))
        ->assertInertia(fn (Assert $page) => $page->where('goalKg', null));
});

it('saves a water goal', function () {
    $user = User::factory()->create();
    $save = fn (mixed $ml) => $this->actingAs($user)->put(route('profile.body.update'), bodyPayload(['current_weight_kg' => 80, 'water_goal_ml' => $ml]));

    $save(3000)->assertSessionDoesntHaveErrors();
    expect($user->profile()->first()->water_goal_ml)->toBe(3000);

    $save(3100)->assertSessionHasErrors('water_goal_ml');
    $save(400)->assertSessionHasErrors('water_goal_ml');

    $save('')->assertSessionDoesntHaveErrors();
    expect($user->profile()->first()->water_goal_ml)->toBeNull();
});

it('names the water goal field in its error message', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->put(route('profile.body.update'), bodyPayload(['current_weight_kg' => 80, 'water_goal_ml' => 2200]));

    $response->assertSessionHasErrors('water_goal_ml');
    expect(session('errors')->first('water_goal_ml'))->toContain('daily water goal')
        ->and(session('errors')->first('water_goal_ml'))->not->toContain('water goal ml');
});
