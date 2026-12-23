<?php

use App\Models\User;
use App\Modules\Admin\Services\AppHealth;
use App\Modules\Reminders\Data\Reminder;
use App\Modules\Reminders\Models\PushFailure;
use App\Modules\Reminders\Notifications\ReminderNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->confirmed = ['auth.password_confirmed_at' => time()];
});

function failedJob(string $error = "RuntimeException: boom\n#0 stack line"): string
{
    $uuid = (string) Str::uuid();
    $payload = ['uuid' => $uuid, 'displayName' => 'App\\Jobs\\SendThing', 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['note' => 'SECRET-PAYLOAD'], 'attempts' => 1];

    DB::table('failed_jobs')->insert([
        'uuid' => $uuid, 'connection' => 'database', 'queue' => 'default',
        'payload' => json_encode($payload), 'exception' => $error, 'failed_at' => now(),
    ]);

    return $uuid;
}

it('counts waiting jobs and the oldest age', function () {
    $this->travelTo(now()->startOfDay()->addHours(12));

    foreach ([5, 1] as $minutes) {
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes($minutes)->timestamp, 'created_at' => now()->timestamp]);
    }

    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/health')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/Health')
        ->where('health.queueWaiting', 2)
        ->where('health.oldestWaitingSeconds', 300));
});

it('shows an empty queue as no oldest age', function () {
    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/health')->assertInertia(fn (Assert $page) => $page
        ->where('health.queueWaiting', 0)
        ->where('health.oldestWaitingSeconds', null)
        ->where('health.failedJobs', 0));
});

it('lists failed jobs and retries or forgets one', function () {
    $long = failedJob(str_repeat('x', 300)."\nsecond line");
    $retry = failedJob();

    $response = actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/health');
    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('health.failedJobs', 2)
        ->where('health.failed', function ($failed) use ($long) {
            $row = collect($failed)->firstWhere('uuid', $long);

            return $row['job'] === 'App\\Jobs\\SendThing'
                && $row['queue'] === 'default'
                && strlen($row['error']) === 200
                && ! str_contains($row['error'], 'second line');
        }));
    expect($response->getContent())->not->toContain('SECRET-PAYLOAD');

    actingAs($this->admin)->withSession($this->confirmed)->post("/admin/health/failed/{$retry}/retry")->assertRedirect();
    expect(DB::table('failed_jobs')->where('uuid', $retry)->exists())->toBeFalse()
        ->and(DB::table('jobs')->count())->toBe(1);

    actingAs($this->admin)->withSession($this->confirmed)->delete("/admin/health/failed/{$long}")->assertRedirect();
    expect(DB::table('failed_jobs')->count())->toBe(0);
});

it('answers 404 for an unknown failed job uuid', function () {
    $uuid = (string) Str::uuid();

    actingAs($this->admin)->withSession($this->confirmed)->post("/admin/health/failed/{$uuid}/retry")->assertNotFound();
    actingAs($this->admin)->withSession($this->confirmed)->delete("/admin/health/failed/{$uuid}")->assertNotFound();
});

it('asks for the password before retry or forget', function () {
    $uuid = failedJob();

    actingAs($this->admin)->post("/admin/health/failed/{$uuid}/retry")->assertRedirect(route('password.confirm'));
    actingAs($this->admin)->delete("/admin/health/failed/{$uuid}")->assertRedirect(route('password.confirm'));
    expect(DB::table('failed_jobs')->count())->toBe(1);
});

it('records a push failure without the endpoint', function () {
    fakeVapid();
    $user = User::factory()->create();
    $device = pushDevice($user);
    Http::fake(['fcm.googleapis.com/*' => Http::response('boom', 500)]);
    Log::spy();

    $user->notify(new ReminderNotification('service_due', new Reminder(
        'vehicle:5:service:1', 'due_soon|2027-01-10|-', 'Service due soon', 'Myvi: due by Jan 10, 2027', '/vehicles/5',
    ), 86400));

    $row = PushFailure::query()->sole();
    expect($row->host)->toBe('fcm.googleapis.com')
        ->and($row->status)->toBe(500)
        ->and($row->expired)->toBeFalse()
        ->and(json_encode($row->getAttributes()))->not->toContain('https://')
        ->not->toContain('/fcm/send/')
        ->not->toContain((string) $device->public_key);

    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/health')->assertInertia(fn (Assert $page) => $page
        ->where('health.pushFailures24h', 1)
        ->where('health.pushFailures7d', 1)
        ->where('health.pushRecent.0.host', 'fcm.googleapis.com'));
});

it('counts push failures per window', function () {
    $this->travelTo(now()->startOfDay()->addHours(12));

    foreach ([1, 3, 10] as $days) {
        PushFailure::query()->create(['host' => 'h', 'status' => 500, 'expired' => false, 'reason' => 'r'])
            ->forceFill(['created_at' => now()->subDays($days)->addHour()])->save();
    }

    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/health')->assertInertia(fn (Assert $page) => $page
        ->where('health.pushFailures24h', 1)
        ->where('health.pushFailures7d', 2));
});

it('flags a late scheduled command', function () {
    $this->travelTo(now()->startOfDay()->addHours(12));
    Cache::forever('admin:schedule:reminders:dispatch', now()->subMinutes(40)->toIso8601String());
    Cache::forever('admin:schedule:insights:generate', now()->subMinutes(40)->toIso8601String());

    actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/health')->assertInertia(fn (Assert $page) => $page
        ->where('health.schedule', function ($schedule) {
            $rows = collect($schedule)->keyBy('command');

            return $rows['reminders:dispatch']['late'] === true
                && $rows['reminders:dispatch']['lastRunAt'] !== null
                && $rows['insights:generate']['late'] === false
                && $rows['model:prune']['lastRunAt'] === null
                && $rows['model:prune']['late'] === true;
        }));
});

it('writes the scheduler heartbeat when each scheduled command succeeds', function () {
    $events = collect(app(Schedule::class)->events());

    foreach (array_keys(AppHealth::SCHEDULE) as $command) {
        expect(Cache::get(AppHealth::cacheKey($command)))->toBeNull();

        $event = $events->first(fn ($e) => str_contains($e->command, " {$command}"));
        expect($event)->not->toBeNull();
        $event->finish(app(), 0);

        expect(Cache::get(AppHealth::cacheKey($command)))->not->toBeNull();
    }
});

it('does not break the send path when the push failure row cannot be stored', function () {
    Schema::drop('push_failures');
    fakeVapid();
    $user = User::factory()->create();
    pushDevice($user);
    Http::fake(['fcm.googleapis.com/*' => Http::response('boom', 500)]);
    Log::spy();

    $user->notify(new ReminderNotification('service_due', new Reminder(
        'vehicle:5:service:1', 'due_soon|2027-01-10|-', 'Service due soon', 'Myvi: due by Jan 10, 2027', '/vehicles/5',
    ), 86400));

    Log::shouldHaveReceived('warning')->once();
});

it('prunes push failures after 30 days', function () {
    $this->travelTo(now()->startOfDay()->addHours(12));

    foreach ([31, 29] as $days) {
        PushFailure::query()->create(['host' => 'h', 'status' => 500, 'expired' => false, 'reason' => 'r'])
            ->forceFill(['created_at' => now()->subDays($days)])->save();
    }

    artisan('model:prune', ['--model' => [PushFailure::class]])->assertSuccessful();

    expect(PushFailure::query()->count())->toBe(1);
});

it('answers 404 to a non-admin', function () {
    $user = User::factory()->create();
    $uuid = failedJob();

    foreach ([['get', '/admin/health'], ['post', "/admin/health/failed/{$uuid}/retry"], ['delete', "/admin/health/failed/{$uuid}"]] as [$method, $url]) {
        actingAs($user)->withSession($this->confirmed)->{$method}($url)->assertNotFound();
    }
    expect(DB::table('failed_jobs')->count())->toBe(1);
});

it('lists only the last 20 failed jobs but counts them all', function () {
    foreach (range(1, 25) as $i) {
        failedJob();
    }

    actingAs($this->admin)->withSession($this->confirmed)->get('/admin/health')->assertInertia(fn (Assert $page) => $page
        ->where('health.failedJobs', 25)
        ->has('health.failed', 20));
});
