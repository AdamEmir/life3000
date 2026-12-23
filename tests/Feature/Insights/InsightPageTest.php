<?php

use App\Models\User;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Jobs\GenerateWeeklyInsightJob;
use App\Modules\Insights\Models\ChatMessage;
use App\Modules\Insights\Models\Insight;
use App\Modules\Llm\Enums\LlmFailure;
use Carbon\CarbonImmutable;
use Database\Factories\InsightFactory;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 02:00:00'); // Tuesday 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    $this->fake = fakeLlm();
});

/**
 * An insight factory for the user's week starting on $monday (Y-m-d).
 */
function insightOfWeek(User $user, string $monday): InsightFactory
{
    $start = CarbonImmutable::parse($monday);

    return Insight::factory()->for($user)->state([
        'period_start' => $start->toDateString(),
        'period_end' => $start->addDays(6)->toDateString(),
    ]);
}

it('shows this week, earlier insights and the chat', function () {
    insightOfWeek($this->user, '2026-12-14')->ready('Protein was short on most days.')->create();
    insightOfWeek($this->user, '2026-12-07')->ready()->create();
    insightOfWeek($this->user, '2026-11-30')->ready()->create();
    insightOfWeek($this->user, '2026-11-23')->failed()->create();
    ChatMessage::factory()->for($this->user)->create(['content' => 'How was my week?']);
    ChatMessage::factory()->for($this->user)->assistant('You logged food on 5 days.')->create();

    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('insights/Index')
            ->where('available', true)
            ->where('thisWeek.periodStart', '2026-12-14')
            ->where('thisWeek.periodEnd', '2026-12-20')
            ->where('thisWeek.insight.status', 'ready')
            ->where('thisWeek.insight.headline', 'Protein was short on most days.')
            ->where('thisWeek.insight.observations.0.area', 'food')
            ->where('thisWeek.insight.observations.0.text', 'You logged food on 5 of 7 days.')
            ->where('thisWeek.insight.suggestion', 'Add a protein food to breakfast.')
            ->where('earlier', fn ($earlier) => collect($earlier)->pluck('periodStart')->all() === ['2026-12-07', '2026-11-30'])
            ->has('chat', 2)
            ->where('chat.0.role', 'user')
            ->where('chat.0.content', 'How was my week?')
            ->where('chat.0.status', 'ready')
            ->where('chat.1.role', 'assistant')
            ->where('chat.1.content', 'You logged food on 5 days.'));
});

it('shows an empty week', function () {
    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('thisWeek.periodStart', '2026-12-14')
            ->where('thisWeek.insight', null)
            ->where('thisWeek.status', 'too_few_days')
            ->where('earlier', [])
            ->where('chat', []));
});

it('sends the fewest logged days a week needs, from the config', function () {
    config(['insights.min_logged_days' => 4]);

    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('thisWeek.status', 'too_few_days')
            ->where('thisWeek.minLoggedDays', 4));

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('insight.status', 'too_few_days')
            ->where('insight.minLoggedDays', 4));
});

it('tells a week not written yet from a week with too few logged days', function () {
    weekOfLogs($this->user, '2026-12-14');

    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('thisWeek.insight', null)
            ->where('thisWeek.status', 'upcoming'));

    insightOfWeek($this->user, '2026-12-14')->ready()->create();

    $this->get(route('insights.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('thisWeek.insight.status', 'ready')
            ->where('thisWeek.status', null));
});

it('reads a stored body defensively', function () {
    insightOfWeek($this->user, '2026-12-14')->create([
        'status' => GenerationStatus::Ready,
        'body' => ['observations' => [['area' => 'food'], 'junk', ['area' => 'weight', 'text' => 'Down 0.4 kg.']]],
    ]);

    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('thisWeek.insight.headline', null)
            ->where('thisWeek.insight.suggestion', null)
            ->where('thisWeek.insight.observations', [['area' => 'weight', 'text' => 'Down 0.4 kg.']]));
});

it('shows at most 12 earlier insights and 50 messages', function () {
    $monday = CarbonImmutable::parse('2026-12-07');
    for ($i = 0; $i < 15; $i++) {
        insightOfWeek($this->user, $monday->subWeeks($i)->toDateString())->ready()->create();
    }
    $messages = ChatMessage::factory()->for($this->user)->count(60)->create();

    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('earlier', 12)
            ->where('earlier.0.periodStart', '2026-12-07')
            ->where('earlier.11.periodStart', $monday->subWeeks(11)->toDateString())
            ->has('chat', 50)
            ->where('chat.0.id', $messages[10]->id)
            ->where('chat.49.id', $messages->last()->id));
});

it('loads only the chat on a partial reload', function () {
    ChatMessage::factory()->for($this->user)->create(['content' => 'Hello']);

    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('chat', fn (Assert $reload) => $reload
                ->where('chat.0.content', 'Hello')
                ->missing('thisWeek')
                ->missing('earlier')));
});

it('never shows another user insights or messages', function () {
    $other = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    insightOfWeek($other, '2026-12-14')->ready()->create();
    insightOfWeek($other, '2026-12-07')->ready()->create();
    ChatMessage::factory()->for($other)->count(2)->create();

    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('thisWeek.insight', null)
            ->where('earlier', [])
            ->where('chat', []));
});

it('retries a failed insight', function () {
    Queue::fake();
    $insight = insightOfWeek($this->user, '2026-12-14')->failed()->create();
    $theirs = insightOfWeek(User::factory()->create(), '2026-12-14')->failed()->create();

    $this->actingAs($this->user)->post(route('insights.retry', $insight))
        ->assertRedirect(route('insights.index'));

    expect($insight->fresh()->status)->toBe(GenerationStatus::Pending);
    Queue::assertPushed(GenerateWeeklyInsightJob::class, fn (GenerateWeeklyInsightJob $job) => $job->insightId === $insight->id);

    $this->post(route('insights.retry', $theirs))->assertNotFound();
    expect($theirs->fresh()->status)->toBe(GenerationStatus::Failed);

    $fail = fn () => Insight::query()->whereKey($insight->id)
        ->update(['status' => GenerationStatus::Failed->value, 'error' => LlmFailure::Error->value]);

    $fail();
    $this->post(route('insights.retry', $insight))->assertSessionHasNoErrors();
    $fail();
    $this->post(route('insights.retry', $insight))->assertSessionHasNoErrors();
    $fail();

    $this->from(route('insights.index'))->post(route('insights.retry', $insight))
        ->assertRedirect(route('insights.index'))
        ->assertSessionHasErrors(['retry' => "You've used today's retries. Try again tomorrow."]);
    expect($insight->fresh()->status)->toBe(GenerationStatus::Failed);
    Queue::assertPushed(GenerateWeeklyInsightJob::class, 3);
});

it('hides AI writes without a provider', function () {
    Queue::fake();
    config(['llm.driver' => null]);
    $insight = insightOfWeek($this->user, '2026-12-14')->failed()->create();
    $failed = ChatMessage::factory()->for($this->user)->failed()->create();
    $pending = ChatMessage::factory()->for($this->user)->pending()->create();

    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('available', false));

    $this->post(route('insights.chat.store'), ['content' => 'Hello'])->assertNotFound();
    $this->post(route('insights.chat.store'), ['content' => ''])->assertNotFound();
    $this->post(route('insights.retry', $insight))->assertNotFound();
    $this->post(route('insights.chat.retry', $failed))->assertNotFound();
    $this->delete(route('insights.chat.destroy', $pending))->assertNotFound();
    $this->delete(route('insights.chat.clear'))->assertNotFound();

    expect(ChatMessage::query()->count())->toBe(2)
        ->and($insight->fresh()->status)->toBe(GenerationStatus::Failed);
    Queue::assertNothingPushed();
});

it('shows the weekly insight on Today', function () {
    $insight = insightOfWeek($this->user, '2026-12-14')->ready('Protein was short on most days.')->create();

    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard')->where('insight', [
            'status' => 'ready',
            'headline' => 'Protein was short on most days.',
            'periodStart' => '2026-12-14',
            'minLoggedDays' => 3,
        ]));

    $insight->delete();

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('insight', [
        'status' => 'too_few_days',
        'headline' => null,
        'periodStart' => '2026-12-14',
        'minLoggedDays' => 3,
    ]));

    weekOfLogs($this->user, '2026-12-14');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('insight', [
        'status' => 'upcoming',
        'headline' => null,
        'periodStart' => '2026-12-14',
        'minLoggedDays' => 3,
    ]));

    insightOfWeek($this->user, '2026-12-14')->create(['updated_at' => now()->subSeconds(601)]);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('insight.status', 'failed')
        ->where('insight.headline', null));

    config(['llm.driver' => null]);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('insight', null));
});
