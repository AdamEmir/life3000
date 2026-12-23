<?php

use App\Models\User;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Models\LlmRequest;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

function call(string $task, int $ms, string $status = 'ok', ?DateTimeInterface $at = null): LlmRequest
{
    $row = LlmRequest::factory()->create(['task' => $task, 'ms' => $ms, 'status' => $status, 'user_id' => null]);
    $row->forceFill(['created_at' => $at ?? now()])->save();

    return $row;
}

it('summarises each task over the period', function () {
    call('meal_text', 10000);
    call('meal_text', 30000);
    call('meal_text', 70000, 'invalid_json');
    call('chat', 5000, 'ok', now()->subDays(10));

    actingAs($this->admin)->get('/admin/ai?period=7d')->assertInertia(fn (Assert $page) => $page
        ->component('admin/AiUsage')
        ->where('period', '7d')
        ->where('usage.overLimit', 1)
        ->where('usage.tasks', function ($tasks) {
            $tasks = collect($tasks)->keyBy('task');

            return $tasks['meal_text']['calls'] === 3
                && $tasks['meal_text']['ok'] === 2
                && $tasks['meal_text']['failures'] === ['invalid_json' => 1]
                && $tasks['meal_text']['medianMs'] === 30000
                && $tasks['chat']['calls'] === 0;
        }));
});

it('falls back to 7 days for an unknown period', function () {
    actingAs($this->admin)->get('/admin/ai?period=bogus')->assertInertia(fn (Assert $page) => $page
        ->where('period', '7d'));
});

it('shows zeros when there were no calls', function () {
    actingAs($this->admin)->get('/admin/ai')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('usage.recent', [])
        ->where('usage.tasks', fn ($tasks) => collect($tasks)->every(fn ($t) => $t['calls'] === 0 && $t['medianMs'] === null)));
});

it('lists the last 50 calls without any user content', function () {
    LlmDraft::factory()->create(['input_text' => 'SECRET-MEAL']);

    foreach (range(1, 60) as $i) {
        call('meal_text', $i, 'ok', now()->subMinutes(61 - $i));
    }

    $response = actingAs($this->admin)->get('/admin/ai');

    $response->assertInertia(fn (Assert $page) => $page
        ->has('usage.recent', 50)
        ->where('usage.recent.0.ms', 60));

    expect($response->getContent())->not->toContain('SECRET-MEAL');
});

it('prunes calls older than 90 days', function () {
    $old = call('chat', 1, 'ok', now()->subDays(91));
    $recent = call('chat', 1, 'ok', now()->subDays(89));

    artisan('model:prune', ['--model' => [LlmRequest::class]])->assertSuccessful();

    expect(LlmRequest::find($old->id))->toBeNull()
        ->and(LlmRequest::find($recent->id))->not->toBeNull();
});

it('answers 404 to a non-admin', function () {
    actingAs(User::factory()->create())->get('/admin/ai')->assertNotFound();
});

it('computes the 90th percentile and the average reply tokens, leaving out calls without tokens', function () {
    foreach ([10000, 20000, 30000, 40000, 50000] as $ms) {
        call('chat', $ms);
    }
    LlmRequest::query()->where('task', 'chat')->orderBy('ms')->get()->each(
        fn ($r, $i) => $r->update(['tokens_out' => [100, 200, 300, null, null][$i]]),
    );
    LlmRequest::query()->where('ms', '>=', 40000)->update(['status' => 'timeout']);

    actingAs($this->admin)->get('/admin/ai')->assertInertia(fn (Assert $page) => $page
        ->where('usage.tasks', function ($tasks) {
            $chat = collect($tasks)->firstWhere('task', 'chat');

            return $chat['p90Ms'] === 46000 && $chat['medianMs'] === 30000 && $chat['avgTokensOut'] === 200;
        }));
});

it('counts ok and failed calls per day and fills empty days with zeros', function () {
    $this->travelTo(now()->startOfDay()->addHours(12));

    $today = now()->startOfDay();
    call('chat', 1, 'ok', $today->addHour());
    call('chat', 1, 'ok', $today->addHours(2));
    call('chat', 1, 'invalid_json', $today->addHours(3));
    call('chat', 1, 'ok', $today->subDays(2)->addHour());

    actingAs($this->admin)->get('/admin/ai?period=7d')->assertInertia(fn (Assert $page) => $page
        ->where('usage.perDay', function ($days) use ($today) {
            $days = collect($days)->keyBy('date');

            return count($days) === 8
                && $days[$today->toDateString()]['ok'] === 2
                && $days[$today->toDateString()]['failed'] === 1
                && $days[$today->subDay()->toDateString()]['ok'] === 0
                && $days[$today->subDay()->toDateString()]['failed'] === 0
                && $days[$today->subDays(2)->toDateString()]['ok'] === 1;
        }));
});

it('uses a window of 24 hours, 7 days or 30 days', function () {
    call('chat', 1, 'ok', now()->subHours(23));
    call('chat', 1, 'ok', now()->subDays(5));
    call('chat', 1, 'ok', now()->subDays(20));
    call('chat', 1, 'ok', now()->subDays(40));

    foreach (['24h' => 1, '7d' => 2, '30d' => 3] as $period => $calls) {
        actingAs($this->admin)->get("/admin/ai?period={$period}")->assertInertia(fn (Assert $page) => $page
            ->where('usage.tasks', fn ($tasks) => collect($tasks)->firstWhere('task', 'chat')['calls'] === $calls));
    }
});

it('gives the per-day chart a heading that says the days are UTC', function () {
    expect(json_decode(file_get_contents(lang_path('en.json')), true))->toHaveKey('AI calls per day (UTC)')
        ->and(json_decode(file_get_contents(lang_path('ms.json')), true))->toHaveKey('AI calls per day (UTC)');
});
