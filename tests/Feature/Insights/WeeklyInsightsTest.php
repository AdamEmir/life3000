<?php

use App\Models\User;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Enums\InsightClaim;
use App\Modules\Insights\Enums\InsightTeaserStatus;
use App\Modules\Insights\Enums\UnwrittenWeek;
use App\Modules\Insights\Jobs\GenerateWeeklyInsightJob;
use App\Modules\Insights\Models\Insight;
use App\Modules\Insights\Services\WeeklyInsights;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Exceptions\LlmRateLimited;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A moment in Kuala Lumpur time.
 */
function klMoment(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, 'Asia/Kuala_Lumpur');
}

beforeEach(function () {
    $this->travelTo('2026-12-22 02:00:00'); // Tuesday 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    $this->fake = fakeLlm();
    $this->insights = app(WeeklyInsights::class);
    $this->week = CarbonImmutable::parse('2026-12-14');
});

it('picks the week to write in local time', function () {
    expect($this->insights->targetWeek(klMoment('2026-12-21 05:59')))->toBeNull()
        ->and($this->insights->targetWeek(klMoment('2026-12-21 06:00'))?->toDateString())->toBe('2026-12-14')
        ->and($this->insights->targetWeek(klMoment('2026-12-23 12:00'))?->toDateString())->toBe('2026-12-14')
        ->and($this->insights->targetWeek(klMoment('2026-12-27 23:59'))?->toDateString())->toBe('2026-12-14')
        ->and($this->insights->lastCompleteWeek(klMoment('2026-12-21 03:00'))->format('Y-m-d H:i'))->toBe('2026-12-14 00:00');
});

it('claims a week once across runs', function () {
    Queue::fake();
    weekOfLogs($this->user, '2026-12-14');

    expect($this->insights->claim($this->user, $this->week))->toBe(InsightClaim::Queued)
        ->and($this->insights->claim($this->user, $this->week))->toBe(InsightClaim::Exists);

    $rows = Insight::all();
    expect($rows)->toHaveCount(1);

    $row = $rows->first();
    expect($row->user_id)->toBe($this->user->id)
        ->and($row->period_start->toDateString())->toBe('2026-12-14')
        ->and($row->period_end->toDateString())->toBe('2026-12-20')
        ->and($row->status)->toBe(GenerationStatus::Pending)
        ->and($row->locale)->toBe('en')
        ->and($row->body)->toBeNull();

    Queue::assertPushed(GenerateWeeklyInsightJob::class, 1);
    Queue::assertPushed(GenerateWeeklyInsightJob::class, fn (GenerateWeeklyInsightJob $job) => $job->insightId === $row->id);
});

it('skips a week with fewer than three logged days', function () {
    Queue::fake();
    weekOfLogs($this->user, '2026-12-14', 2);

    expect($this->insights->claim($this->user, $this->week))->toBe(InsightClaim::TooFewDays)
        ->and(Insight::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('tells a week not written yet from a week with too few logged days on Today', function () {
    Queue::fake();
    $mondayEarly = klMoment('2026-12-21 03:00')->utc();

    expect($this->insights->teaser($this->user, $mondayEarly)?->status)->toBe(InsightTeaserStatus::TooFewDays)
        ->and($this->insights->thisWeek($this->user, $mondayEarly)->status)->toBe(UnwrittenWeek::TooFewDays);

    weekOfLogs($this->user, '2026-12-14');

    expect($this->insights->teaser($this->user, $mondayEarly))
        ->status->toBe(InsightTeaserStatus::Upcoming)
        ->headline->toBeNull()
        ->periodStart->toBe('2026-12-14')
        ->and($this->insights->thisWeek($this->user, $mondayEarly)->status)->toBe(UnwrittenWeek::Upcoming)
        ->and($this->insights->teaser($this->user, CarbonImmutable::now())?->status)->toBe(InsightTeaserStatus::Upcoming);

    $this->insights->claim($this->user, $this->week);

    expect($this->insights->teaser($this->user, CarbonImmutable::now())?->status)->toBe(InsightTeaserStatus::Pending)
        ->and($this->insights->thisWeek($this->user, CarbonImmutable::now())->status)->toBeNull();
});

it('rolls the claim back when queueing fails', function () {
    Exceptions::fake();
    weekOfLogs($this->user, '2026-12-14');

    config(['queue.default' => 'missing']);

    expect($this->insights->generateDue(CarbonImmutable::now()))->toBe(0)
        ->and(Insight::query()->count())->toBe(0);
    Exceptions::assertReported(InvalidArgumentException::class);

    config(['queue.default' => 'database', 'queue.connections.database.table' => 'missing_jobs']);

    expect($this->insights->generateDue(CarbonImmutable::now()))->toBe(0)
        ->and(Insight::query()->count())->toBe(0);
    Exceptions::assertReported(QueryException::class);

    config(['queue.default' => 'sync']);

    expect($this->insights->generateDue(CarbonImmutable::now()))->toBe(1)
        ->and(Insight::query()->sole()->status)->toBe(GenerationStatus::Ready);
});

it('queues the job on the database queue together with the claim', function () {
    config(['queue.default' => 'database']);
    weekOfLogs($this->user, '2026-12-14');

    expect($this->insights->generateDue(CarbonImmutable::now()))->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(Insight::query()->sole()->status)->toBe(GenerationStatus::Pending);

    expect($this->insights->generateDue(CarbonImmutable::now()))->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(1);
});

it('retries a failed insight within the daily limit', function () {
    Queue::fake();
    $insight = Insight::factory()->for($this->user)->failed()->create();
    $ready = Insight::factory()->for($this->user)->ready()->create(['period_start' => '2026-12-07', 'period_end' => '2026-12-13']);

    $retried = $this->insights->retry($insight);

    expect($retried->status)->toBe(GenerationStatus::Pending)
        ->and($retried->error)->toBeNull()
        ->and($insight->fresh()->status)->toBe(GenerationStatus::Pending);
    Queue::assertPushed(GenerateWeeklyInsightJob::class, fn (GenerateWeeklyInsightJob $job) => $job->insightId === $insight->id);

    expect($this->insights->retry($ready)->status)->toBe(GenerationStatus::Ready)
        ->and($ready->fresh()->status)->toBe(GenerationStatus::Ready);
    Queue::assertPushed(GenerateWeeklyInsightJob::class, 1);

    $fail = fn () => $insight->forceFill(['status' => GenerationStatus::Failed, 'error' => LlmFailure::Error])->save();

    $fail();
    $this->insights->retry($insight);
    $fail();
    $this->insights->retry($insight);
    $fail();

    expect(fn () => $this->insights->retry($insight))->toThrow(LlmRateLimited::class)
        ->and($insight->fresh()->status)->toBe(GenerationStatus::Failed);
    Queue::assertPushed(GenerateWeeklyInsightJob::class, 3);

    $this->travel(25)->hours();

    expect($this->insights->retry($insight)->status)->toBe(GenerationStatus::Pending);
    Queue::assertPushed(GenerateWeeklyInsightJob::class, 4);
});

it('retries in the user current locale', function () {
    Queue::fake();
    $insight = Insight::factory()->for($this->user)->failed()->create(['locale' => 'en']);
    $this->user->update(['locale' => 'ms']);

    expect($this->insights->retry($insight->fresh())->locale)->toBe('ms');
});

it('reports an insight stuck pending as failed', function () {
    $stuck = Insight::factory()->for($this->user)->create(['updated_at' => now()->subSeconds(601)]);
    $waiting = Insight::factory()->for($this->user)->create([
        'period_start' => '2026-12-07', 'period_end' => '2026-12-13', 'updated_at' => now()->subSeconds(599),
    ]);

    expect($this->insights->refresh($stuck, CarbonImmutable::now())->status)->toBe(GenerationStatus::Failed)
        ->and($stuck->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($stuck->fresh()->error)->toBe(LlmFailure::Timeout)
        ->and($this->insights->refresh($waiting, CarbonImmutable::now())->status)->toBe(GenerationStatus::Pending)
        ->and($waiting->fresh()->status)->toBe(GenerationStatus::Pending);
});

it('deletes insights with the account', function () {
    $other = User::factory()->create();
    Insight::factory()->for($this->user)->ready()->create();
    $kept = Insight::factory()->for($other)->ready()->create();

    $this->user->delete();

    expect(Insight::query()->pluck('id')->all())->toBe([$kept->id]);
});

it('shows the insights page to a signed-in user', function () {
    $this->withoutVite();

    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('insights/Index')->where('available', true));

    auth()->logout();

    $this->get(route('insights.index'))->assertRedirect(route('login'));
});

it('claims no insight for a disabled account', function () {
    config(['queue.default' => 'database']);
    weekOfLogs($this->user, '2026-12-14');
    $this->user->forceFill(['disabled_at' => now()])->save();

    expect($this->insights->generateDue(CarbonImmutable::now()))->toBe(0)
        ->and(Insight::query()->count())->toBe(0);
});
