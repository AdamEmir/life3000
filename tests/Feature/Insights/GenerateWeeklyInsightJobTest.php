<?php

use App\Models\User;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Enums\InsightClaim;
use App\Modules\Insights\Jobs\GenerateWeeklyInsightJob;
use App\Modules\Insights\Models\Insight;
use App\Modules\Insights\Services\InsightContext;
use App\Modules\Insights\Services\WeeklyInsights;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Tasks\GenerateWeeklyInsight;
use App\Modules\Llm\Tasks\InsightPrompt;
use Carbon\CarbonImmutable;
use Illuminate\Queue\TimeoutExceededException;

beforeEach(function () {
    $this->travelTo('2026-12-22 02:00:00'); // Tuesday 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    $this->fake = fakeLlm();
});

/**
 * Run the job for an insight the way the worker does.
 */
function runInsightJob(int $insightId): void
{
    (new GenerateWeeklyInsightJob($insightId))->handle(app(InsightContext::class), app(GenerateWeeklyInsight::class));
}

it('writes the insight in the user language from the week summary', function () {
    $this->user->update(['locale' => 'ms']);
    weekOfLogs($this->user, '2026-12-14');

    expect(app(WeeklyInsights::class)->claim($this->user, CarbonImmutable::parse('2026-12-14')))->toBe(InsightClaim::Queued);

    $insight = Insight::query()->sole();
    expect($insight->status)->toBe(GenerationStatus::Ready)
        ->and($insight->locale)->toBe('ms')
        ->and($insight->body['suggestion'])->toBe('Add a protein food to breakfast, like eggs or tofu, on at least 4 days next week.');

    $calls = $this->fake->calls();
    expect($calls)->toHaveCount(1);

    [$system, $data] = $calls[0]['messages'];
    expect($system->text)->toContain('Malay')
        ->and($data->text)->toStartWith(InsightPrompt::DATA_PREFIX);

    $summary = json_decode(substr($data->text, strpos($data->text, "\n") + 1), true, flags: JSON_THROW_ON_ERROR);
    expect($summary['week'])->toBe(['from' => '2026-12-14', 'to' => '2026-12-20'])
        ->and($data->text)->not->toContain('Breakfast');
});

it('stores a failure', function () {
    $timeout = Insight::factory()->for($this->user)->create(['period_start' => '2026-11-30', 'period_end' => '2026-12-06']);
    $empty = Insight::factory()->for($this->user)->create(['period_start' => '2026-12-07', 'period_end' => '2026-12-13']);
    $garbled = Insight::factory()->for($this->user)->create(['period_start' => '2026-12-14', 'period_end' => '2026-12-20']);

    $this->fake->failWith(LlmFailure::Timeout);
    GenerateWeeklyInsightJob::dispatch($timeout->id);

    $this->fake->respondWith('{"headline":""}');
    GenerateWeeklyInsightJob::dispatch($empty->id);

    $this->fake->respondWith('not json');
    GenerateWeeklyInsightJob::dispatch($garbled->id);

    foreach ([[$timeout, LlmFailure::Timeout], [$empty, LlmFailure::NothingFound], [$garbled, LlmFailure::InvalidJson]] as [$insight, $failure]) {
        $insight->refresh();
        expect($insight->status)->toBe(GenerationStatus::Failed)
            ->and($insight->error)->toBe($failure)
            ->and($insight->body)->toBeNull();
    }
});

it('marks the insight when the worker gives up on the job', function () {
    $killed = Insight::factory()->for($this->user)->create(['period_start' => '2026-12-07', 'period_end' => '2026-12-13']);
    $crashed = Insight::factory()->for($this->user)->create();

    (new GenerateWeeklyInsightJob($killed->id))->failed(new TimeoutExceededException('Timed out.'));
    (new GenerateWeeklyInsightJob($crashed->id))->failed(new RuntimeException('Crashed.'));

    expect($killed->fresh()->error)->toBe(LlmFailure::Timeout)
        ->and($crashed->fresh()->error)->toBe(LlmFailure::Error)
        ->and($crashed->fresh()->status)->toBe(GenerationStatus::Failed);

    $job = new GenerateWeeklyInsightJob($killed->id);
    expect($job->tries)->toBe(1)
        ->and($job->failOnTimeout)->toBeTrue()
        ->and($job->timeout)->toBe((int) ceil(config('llm.timeout_ms') / 1000) + 20);
});

it('leaves a row that is no longer pending alone', function () {
    $stale = Insight::factory()->for($this->user)->failed()->create();

    runInsightJob($stale->id);
    runInsightJob(999999);

    expect($stale->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($stale->fresh()->body)->toBeNull()
        ->and($this->fake->calls())->toBe([]);
});

it('never overwrites a row that stopped being pending while the model answered', function () {
    $insight = Insight::factory()->for($this->user)->create();
    $copy = Insight::query()->findOrFail($insight->id);

    expect($insight->markFailed(LlmFailure::Timeout))->toBeTrue()
        ->and($copy->markReady(['headline' => 'Late'], 'model'))->toBeFalse()
        ->and($copy->status)->toBe(GenerationStatus::Pending)
        ->and($insight->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($insight->fresh()->body)->toBeNull();
});
