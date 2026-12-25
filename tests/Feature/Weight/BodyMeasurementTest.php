<?php

use App\Models\User;
use App\Modules\Profile\Models\Profile;
use App\Modules\Weight\Models\BodyMeasurement;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-25 04:00:00');
});

function measuredUser(?int $height = null, array $attrs = []): User
{
    $user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur'] + $attrs);
    if ($height !== null) {
        Profile::factory()->for($user)->create(['height_cm' => $height]);
    }

    return $user;
}

it('logs measurements', function () {
    $user = measuredUser();

    $this->actingAs($user)
        ->post(route('weight.measurements.store'), ['measured_on' => '2026-12-25', 'waist_cm' => '84,5', 'hip_cm' => 98])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Measurements saved.');

    $row = $user->bodyMeasurements()->sole();
    expect($row->waist_cm)->toBe('84.5')
        ->and($row->hip_cm)->toBe('98.0')
        ->and($row->chest_cm)->toBeNull()
        ->and($row->thigh_cm)->toBeNull();
});

it('merges a same-day save', function () {
    $user = measuredUser();
    $post = fn (array $d) => $this->actingAs($user)->post(route('weight.measurements.store'), ['measured_on' => '2026-12-25'] + $d);

    $post(['waist_cm' => 84.5]);
    $post(['hip_cm' => 98.0]);
    $row = $user->bodyMeasurements()->sole();
    expect($row->waist_cm)->toBe('84.5')->and($row->hip_cm)->toBe('98.0');

    $post(['waist_cm' => 84.0]);
    $row = $user->bodyMeasurements()->sole();
    expect($row->waist_cm)->toBe('84.0')->and($row->hip_cm)->toBe('98.0');
});

it('needs at least one site', function () {
    $user = measuredUser();

    $this->actingAs($user)
        ->post(route('weight.measurements.store'), ['measured_on' => '2026-12-25'])
        ->assertSessionHasErrors(['waist_cm' => 'Enter at least one measurement.']);

    expect($user->bodyMeasurements()->count())->toBe(0);
});

it('checks plausible ranges', function () {
    $user = measuredUser();
    $post = fn (array $d) => $this->actingAs($user)->post(route('weight.measurements.store'), ['measured_on' => '2026-12-25'] + $d);

    $post(['waist_cm' => 33])->assertSessionHasErrors('waist_cm');
    $post(['waist_cm' => 200.1])->assertSessionHasErrors('waist_cm');
    $post(['arm_cm' => 14.9])->assertSessionHasErrors('arm_cm');
    $post(['neck_cm' => 70.1])->assertSessionHasErrors('neck_cm');
    $post(['waist_cm' => 84.55])->assertSessionHasErrors('waist_cm');
    expect($user->bodyMeasurements()->count())->toBe(0);

    $post(['thigh_cm' => 100])->assertSessionHasNoErrors();
    expect($user->bodyMeasurements()->sole()->thigh_cm)->toBe('100.0');
});

it('refuses a future date', function () {
    $this->actingAs(measuredUser())
        ->post(route('weight.measurements.store'), ['measured_on' => '2026-12-26', 'waist_cm' => 84])
        ->assertSessionHasErrors(['measured_on' => "The date can't be in the future."]);
});

it("uses the user's today", function () {
    $this->travelTo('2026-12-24 17:00:00');
    $user = measuredUser();

    $this->actingAs($user)
        ->post(route('weight.measurements.store'), ['measured_on' => '2026-12-25', 'waist_cm' => 84])
        ->assertSessionHasNoErrors();

    expect($user->bodyMeasurements()->count())->toBe(1);
});

it('edits and clears a site', function () {
    $user = measuredUser();
    $row = $user->bodyMeasurements()->create(['measured_on' => '2026-12-20', 'waist_cm' => 84.5, 'hip_cm' => 98.0]);

    $this->actingAs($user)
        ->put(route('weight.measurements.update', $row->id), ['measured_on' => '2026-12-20', 'waist_cm' => 84.0, 'hip_cm' => ''])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Measurements updated.');

    $row->refresh();
    expect($row->waist_cm)->toBe('84.0')->and($row->hip_cm)->toBeNull();
});

it('refuses moving onto a day that has measurements', function () {
    $user = measuredUser();
    $user->bodyMeasurements()->create(['measured_on' => '2026-12-01', 'waist_cm' => 85]);
    $second = $user->bodyMeasurements()->create(['measured_on' => '2026-12-02', 'waist_cm' => 84]);

    $this->actingAs($user)
        ->put(route('weight.measurements.update', $second->id), ['measured_on' => '2026-12-01', 'waist_cm' => 84])
        ->assertSessionHasErrors(['measured_on' => 'You already have measurements for that day.']);
});

it("deletes own measurements and 404s for another user's", function () {
    $user = measuredUser();
    $other = measuredUser();
    $mine = $user->bodyMeasurements()->create(['measured_on' => '2026-12-20', 'waist_cm' => 84]);
    $theirs = $other->bodyMeasurements()->create(['measured_on' => '2026-12-20', 'waist_cm' => 90]);

    $this->actingAs($user)
        ->put(route('weight.measurements.update', $theirs->id), ['measured_on' => '2026-12-20', 'waist_cm' => 70])
        ->assertNotFound();
    $this->actingAs($user)->delete(route('weight.measurements.destroy', $theirs->id))->assertNotFound();
    expect($theirs->refresh()->waist_cm)->toBe('90.0');

    $this->actingAs($user)
        ->delete(route('weight.measurements.destroy', $mine->id))
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Measurements deleted.');
    expect(BodyMeasurement::find($mine->id))->toBeNull();
});

it('summarises each site over the range', function () {
    $user = measuredUser();
    foreach ([['2026-06-01', 95.0, null], ['2026-10-01', 88.0, null], ['2026-11-01', 86.0, 99.0], ['2026-12-20', 84.5, 98.0]] as [$d, $w, $h]) {
        $user->bodyMeasurements()->create(['measured_on' => $d, 'waist_cm' => $w, 'hip_cm' => $h]);
    }

    $this->actingAs($user)->get('/weight/measurements')->assertInertia(fn (Assert $page) => $page
        ->component('weight/Measurements')
        ->where('range', '3m')
        ->where('sites.0.site', 'waist')
        ->where('sites.0.latestCm', 84.5)
        ->where('sites.0.latestOn', '2026-12-20')
        ->where('sites.0.changeCm', -3.5)
        ->has('sites.0.points', 3)
        ->where('sites.1.site', 'hip')
        ->where('sites.1.changeCm', -1)
        ->has('entries.data', 4)
        ->where('today', '2026-12-25'));

    $this->actingAs($user)->get('/weight/measurements?range=all')
        ->assertInertia(fn (Assert $page) => $page->where('sites.0.changeCm', -10.5));

    $this->actingAs($user)->get('/weight/measurements?range=1m')
        ->assertInertia(fn (Assert $page) => $page->has('sites.0.points', 1)->where('sites.0.changeCm', null));

    $this->actingAs($user)->get('/weight/measurements?range=bogus')
        ->assertInertia(fn (Assert $page) => $page->where('range', '3m'));
});

it('computes the waist-to-height ratio', function (float $waist, float $ratio, string $band) {
    $user = measuredUser(170);
    $user->bodyMeasurements()->create(['measured_on' => '2026-12-20', 'waist_cm' => $waist]);

    $this->actingAs($user)->get('/weight/measurements')->assertInertia(fn (Assert $page) => $page
        ->where('ratio.ratio', $ratio)
        ->where('ratio.band', $band)
        ->where('ratio.waistCm', fn ($v) => (float) $v === $waist)
        ->where('ratio.measuredOn', '2026-12-20')
        ->where('hasHeight', true));
})->with([
    [83.0, 0.49, 'healthy'],
    [67.0, 0.39, 'low'],
    [68.0, 0.4, 'healthy'],
    [102.0, 0.6, 'high'],
]);

it('bands the ratio from the shown value', function () {
    $user = measuredUser(170);
    $user->bodyMeasurements()->create(['measured_on' => '2026-12-20', 'waist_cm' => 84.9]);

    $this->actingAs($user)->get('/weight/measurements')->assertInertia(fn (Assert $page) => $page
        ->where('ratio.ratio', 0.5)
        ->where('ratio.band', 'increased'));
});

it('uses the latest waist of all time for the ratio', function () {
    $user = measuredUser(170);
    $user->bodyMeasurements()->create(['measured_on' => '2026-01-10', 'waist_cm' => 100]);
    $user->bodyMeasurements()->create(['measured_on' => '2026-12-20', 'hip_cm' => 98]);

    $this->actingAs($user)->get('/weight/measurements?range=1m')->assertInertia(fn (Assert $page) => $page
        ->where('ratio.waistCm', 100)
        ->where('ratio.measuredOn', '2026-01-10'));
});

it('shows no ratio without height or waist', function () {
    $user = measuredUser();
    $user->bodyMeasurements()->create(['measured_on' => '2026-12-20', 'waist_cm' => 84]);
    $this->actingAs($user)->get('/weight/measurements')
        ->assertInertia(fn (Assert $page) => $page->where('ratio', null)->where('hasHeight', false));

    $other = measuredUser(170);
    $other->bodyMeasurements()->create(['measured_on' => '2026-12-20', 'hip_cm' => 98]);
    $this->actingAs($other)->get('/weight/measurements')
        ->assertInertia(fn (Assert $page) => $page->where('ratio', null)->where('hasHeight', true));
});

it('keeps measurement routes behind web, auth and verified', function () {
    foreach (['index', 'store', 'update', 'destroy'] as $name) {
        $middleware = Route::getRoutes()->getByName("weight.measurements.$name")->gatherMiddleware();
        expect($middleware)->toContain('web', 'auth', 'verified');
    }

    $this->get('/weight/measurements')->assertRedirect(route('login'));
});
