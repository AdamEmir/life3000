<?php

use App\Models\User;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Models\Insight;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    $this->fake = fakeLlm();
});

it('writes at 06:00 local on Monday', function () {
    weekOfLogs($this->user, '2026-12-14');

    $this->travelTo('2026-12-20 21:00:00'); // Monday 05:00 in Kuala Lumpur
    $this->artisan('insights:generate')->expectsOutput('Queued 0 weekly insights.')->assertExitCode(0);
    expect(Insight::query()->count())->toBe(0);

    $this->travelTo('2026-12-20 22:00:00'); // Monday 06:00 in Kuala Lumpur
    $this->artisan('insights:generate')->expectsOutput('Queued 1 weekly insights.')->assertExitCode(0);

    $insight = Insight::query()->sole();
    expect($insight->user_id)->toBe($this->user->id)
        ->and($insight->period_start->toDateString())->toBe('2026-12-14')
        ->and($insight->status)->toBe(GenerationStatus::Ready)
        ->and($insight->body['headline'])->toBe('Protein was short on most days, and your weight trend kept going down.')
        ->and($insight->body['observations'])->toHaveCount(3)
        ->and($insight->model)->toBe('Muse-Glimmer-1.5')
        ->and($insight->error)->toBeNull();

    $this->travelTo('2026-12-20 23:00:00');
    $this->artisan('insights:generate')->expectsOutput('Queued 0 weekly insights.');
    expect(Insight::query()->count())->toBe(1);
});

it('waits until 06:00 in New York', function () {
    $this->user->delete();
    $newYork = User::factory()->create(['timezone' => 'America/New_York']);
    weekOfLogs($newYork, '2026-12-14');

    $this->travelTo('2026-12-20 22:00:00'); // Sunday 17:00 in New York
    $this->artisan('insights:generate')->expectsOutput('Queued 0 weekly insights.');
    expect(Insight::query()->count())->toBe(0);

    $this->travelTo('2026-12-21 10:00:00'); // Monday 05:00 in New York
    $this->artisan('insights:generate')->expectsOutput('Queued 0 weekly insights.');
    expect(Insight::query()->count())->toBe(0);

    $this->travelTo('2026-12-21 11:00:00'); // Monday 06:00 in New York
    $this->artisan('insights:generate')->expectsOutput('Queued 1 weekly insights.');
    expect(Insight::query()->sole()->period_start->toDateString())->toBe('2026-12-14');
});

it('catches up later in the week but never an older week', function () {
    weekOfLogs($this->user, '2026-12-14');
    $older = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    weekOfLogs($older, '2026-12-07');

    $this->travelTo('2026-12-23 04:00:00'); // Wednesday 12:00 in Kuala Lumpur
    $this->artisan('insights:generate')->expectsOutput('Queued 1 weekly insights.');

    expect(Insight::query()->sole()->only(['user_id', 'status']))->toBe([
        'user_id' => $this->user->id,
        'status' => GenerationStatus::Ready,
    ])->and(Insight::query()->sole()->period_start->toDateString())->toBe('2026-12-14');
});

it('writes the last complete week now for one user', function () {
    weekOfLogs($this->user, '2026-12-14');
    $sparse = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    weekOfLogs($sparse, '2026-12-14', 1);

    $this->travelTo('2026-12-20 19:00:00'); // Monday 03:00 in Kuala Lumpur, before the hourly run would write it

    $this->artisan('insights:generate', ['--user' => $this->user->id, '--now' => true])
        ->expectsOutput('Queued the insight for the week of 2026-12-14.')
        ->assertExitCode(0);
    expect(Insight::query()->sole()->status)->toBe(GenerationStatus::Ready);

    $this->artisan('insights:generate', ['--user' => $this->user->id, '--now' => true])
        ->expectsOutput('An insight for the week of 2026-12-14 already exists.')
        ->assertExitCode(0);

    $this->artisan('insights:generate', ['--user' => $sparse->id, '--now' => true])
        ->expectsOutput('Not enough logs for the week of 2026-12-14: logged on 1 of 7 days (needs 3).')
        ->assertExitCode(0);

    $this->artisan('insights:generate', ['--now' => true])->assertExitCode(1);
    $this->artisan('insights:generate', ['--user' => 999999])->assertExitCode(1);
    $this->artisan('insights:generate', ['--user' => 999999, '--now' => true])->assertExitCode(1);

    expect(Insight::query()->count())->toBe(1);
});

it('generates for one user only with --user', function () {
    weekOfLogs($this->user, '2026-12-14');
    $other = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    weekOfLogs($other, '2026-12-14');

    $this->travelTo('2026-12-20 19:00:00'); // Monday 03:00 in Kuala Lumpur
    $this->artisan('insights:generate', ['--user' => $this->user->id])->expectsOutput('Queued 0 weekly insights.');

    $this->travelTo('2026-12-22 02:00:00');
    $this->artisan('insights:generate', ['--user' => $this->user->id])->expectsOutput('Queued 1 weekly insights.');

    expect(Insight::query()->pluck('user_id')->all())->toBe([$this->user->id]);
});

it('does nothing without a provider', function () {
    config(['llm.driver' => null]);
    weekOfLogs($this->user, '2026-12-14');
    $this->travelTo('2026-12-22 02:00:00');

    $this->artisan('insights:generate')
        ->expectsOutput('No LLM provider configured. Nothing generated.')
        ->assertExitCode(0);
    $this->artisan('insights:generate', ['--user' => $this->user->id, '--now' => true])
        ->expectsOutput('No LLM provider configured. Nothing generated.')
        ->assertExitCode(0);

    expect(Insight::query()->count())->toBe(0)
        ->and($this->fake->calls())->toBe([]);
});

it('runs hourly and prunes finished insights after a year', function () {
    $events = collect(app(Schedule::class)->events());
    $generate = $events->first(fn (Event $event) => str_contains((string) $event->command, 'insights:generate'));
    $prune = $events->first(fn (Event $event) => str_contains((string) $event->command, 'model:prune'));

    expect($generate?->expression)->toBe('0 * * * *')
        ->and($generate?->withoutOverlapping)->toBeTrue()
        ->and($generate?->onOneServer)->toBeTrue()
        ->and($prune?->command)->toContain('Insight')
        ->and($prune?->command)->toContain('LlmDraft')
        ->and($prune?->command)->toContain('SentReminder');

    Insight::factory()->for($this->user)->ready()->create([
        'period_start' => '2025-12-15', 'period_end' => '2025-12-21', 'created_at' => now()->subWeeks(53),
    ]);
    $recent = Insight::factory()->for($this->user)->ready()->create([
        'period_start' => '2025-12-29', 'period_end' => '2026-01-04', 'created_at' => now()->subWeeks(51),
    ]);

    $stuck = Insight::factory()->for($this->user)->create([
        'period_start' => '2025-12-08', 'period_end' => '2025-12-14', 'created_at' => now()->subWeeks(53),
    ]);

    $this->artisan('model:prune', ['--model' => [Insight::class]])->assertExitCode(0);

    expect(Insight::query()->orderBy('id')->pluck('id')->all())->toBe([$recent->id, $stuck->id]);
});
