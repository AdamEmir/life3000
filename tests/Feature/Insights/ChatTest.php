<?php

use App\Models\User;
use App\Modules\Insights\Enums\ChatRole;
use App\Modules\Insights\Enums\GenerationStatus;
use App\Modules\Insights\Jobs\AnswerChatJob;
use App\Modules\Insights\Models\ChatMessage;
use App\Modules\Insights\Services\ChatThread;
use App\Modules\Insights\Services\InsightContext;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Tasks\AnswerChat;
use App\Modules\Llm\Tasks\InsightPrompt;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-22 02:00:00'); // Tuesday 10:00 in Kuala Lumpur
    $this->user = User::factory()->create(['timezone' => 'Asia/Kuala_Lumpur']);
    $this->fake = fakeLlm();
});

/**
 * Run the chat job for an answer the way the worker does.
 */
function runChatJob(int $messageId): void
{
    (new AnswerChatJob($messageId))->handle(app(ChatThread::class), app(InsightContext::class), app(AnswerChat::class));
}

/**
 * Alternating earlier messages of the user (question 0, answer 1, question 2, ...), all ready, oldest first.
 */
function earlierChat(User $user, int $count, ?string $text = null): void
{
    for ($i = 0; $i < $count; $i++) {
        ChatMessage::factory()->for($user)->create([
            'role' => $i % 2 === 0 ? ChatRole::User : ChatRole::Assistant,
            'content' => $text ?? ($i % 2 === 0 ? "Question {$i}" : "Answer {$i}"),
        ]);
    }
}

it('sends a message and queues the answer', function () {
    Queue::fake();

    $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => '  How was my protein?  '])
        ->assertRedirect(route('insights.index'))
        ->assertSessionHasNoErrors();

    [$question, $answer] = ChatMessage::query()->orderBy('id')->get();
    expect($question->user_id)->toBe($this->user->id)
        ->and($question->role)->toBe(ChatRole::User)
        ->and($question->content)->toBe('How was my protein?')
        ->and($question->status)->toBe(GenerationStatus::Ready)
        ->and($answer->user_id)->toBe($this->user->id)
        ->and($answer->role)->toBe(ChatRole::Assistant)
        ->and($answer->content)->toBeNull()
        ->and($answer->status)->toBe(GenerationStatus::Pending);

    Queue::assertPushed(AnswerChatJob::class, fn (AnswerChatJob $job) => $job->messageId === $answer->id);
    Queue::assertPushed(AnswerChatJob::class, 1);
});

it('answers with the summary and the recent messages', function () {
    earlierChat($this->user, 12);

    $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => 'And fat?'])
        ->assertSessionHasNoErrors();

    $answer = ChatMessage::query()->orderByDesc('id')->first();
    expect($answer->role)->toBe(ChatRole::Assistant)
        ->and($answer->status)->toBe(GenerationStatus::Ready)
        ->and($answer->content)->toStartWith('From your logs, protein averaged about 82 g a day')
        ->and($answer->content)->toContain("\n- Add eggs or tofu to breakfast")
        ->and($answer->error)->toBeNull();

    $calls = $this->fake->calls();
    expect($calls)->toHaveCount(1);

    $messages = $calls[0]['messages'];
    expect($messages)->toHaveCount(12)
        ->and($messages[0]->role)->toBe('system')
        ->and($messages[1]->role)->toBe('user')
        ->and($messages[1]->text)->toStartWith(InsightPrompt::DATA_PREFIX.' (JSON):')
        ->and($calls[0]['options']->task)->toBe(LlmTask::Chat);

    $summary = json_decode(substr($messages[1]->text, strpos($messages[1]->text, "\n") + 1), true, flags: JSON_THROW_ON_ERROR);
    expect($summary['today'])->toBe('2026-12-22');

    $history = array_slice($messages, 2);
    expect(array_map(fn (LlmMessage $m) => [$m->role, $m->text], $history))->toBe([
        ['assistant', 'Answer 3'],
        ['user', 'Question 4'],
        ['assistant', 'Answer 5'],
        ['user', 'Question 6'],
        ['assistant', 'Answer 7'],
        ['user', 'Question 8'],
        ['assistant', 'Answer 9'],
        ['user', 'Question 10'],
        ['assistant', 'Answer 11'],
        ['user', 'And fat?'],
    ]);
});

it('keeps the history under the size budget', function () {
    Queue::fake();
    earlierChat($this->user, 9, str_repeat('a', 1900));

    $answer = app(ChatThread::class)->send($this->user, 'And fat?');
    $history = app(ChatThread::class)->history($answer);

    $total = array_sum(array_map(fn (LlmMessage $m) => mb_strlen($m->text), $history));
    expect($total)->toBeLessThanOrEqual(8000)
        ->and($history)->toHaveCount(5)
        ->and(end($history)->text)->toBe('And fat?')
        ->and(end($history)->role)->toBe('user');

    $long = ChatMessage::factory()->for($this->user)->create(['content' => str_repeat('b', 2000)]);
    $only = ChatMessage::factory()->for($this->user)->pending()->make();
    $only->id = $long->id + 1;

    config(['insights.chat_history_chars' => 100]);
    expect(app(ChatThread::class)->history($only))->toHaveCount(1);
});

it('leaves failed answers and later messages out of the history', function () {
    Queue::fake();
    ChatMessage::factory()->for($this->user)->create(['content' => 'First']);
    ChatMessage::factory()->for($this->user)->failed()->create();
    $answer = app(ChatThread::class)->send($this->user, 'Second');
    ChatMessage::factory()->for(User::factory()->create())->create(['content' => 'Not mine']);

    expect(array_map(fn (LlmMessage $m) => $m->text, app(ChatThread::class)->history($answer)))->toBe(['First', 'Second']);
});

it('answers in the user current language', function () {
    $this->user->update(['locale' => 'ms']);

    $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => 'How was my week?']);

    expect($this->fake->calls()[0]['messages'][0]->text)->toContain('Malay');
});

it('refuses an empty or too long message', function () {
    Queue::fake();

    foreach (['', '   ', str_repeat('a', 2001)] as $content) {
        $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => $content])
            ->assertSessionHasErrors('content');
    }

    $this->post(route('insights.chat.store'), [])->assertSessionHasErrors('content');
    $this->post(route('insights.chat.store'), ['content' => ['a']])->assertSessionHasErrors('content');

    expect(ChatMessage::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('removes control characters from a message', function () {
    Queue::fake();

    $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => "\u{0000}\u{0007}  "])
        ->assertSessionHasErrors('content');
    $this->post(route('insights.chat.store'), ['content' => "Line one\u{0000}\nline\ttwo\u{001B}"])
        ->assertSessionHasNoErrors();

    expect(ChatMessage::query()->where('role', 'user')->sole()->content)->toBe("Line one\nline\ttwo");
});

it('keeps one pending answer per user', function () {
    Queue::fake();

    $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => 'First']);
    $this->from(route('insights.index'))->post(route('insights.chat.store'), ['content' => 'Second'])
        ->assertRedirect(route('insights.index'))
        ->assertSessionHasErrors(['content' => 'Wait for the answer to your last message.']);

    expect(ChatMessage::query()->count())->toBe(2);
    Queue::assertPushed(AnswerChatJob::class, 1);

    expect(fn () => DB::transaction(fn () => ChatMessage::factory()->for($this->user)->pending()->create()))
        ->toThrow(UniqueConstraintViolationException::class);

    $other = User::factory()->create();
    $this->actingAs($other)->post(route('insights.chat.store'), ['content' => 'Mine'])->assertSessionHasNoErrors();
    expect($other->chatMessages()->count())->toBe(2);
});

it('refuses a send that loses the race for the pending answer', function () {
    Queue::fake();

    // Another request claims the pending answer between the check and the insert.
    Event::listen('eloquent.created: '.ChatMessage::class, function (ChatMessage $message) {
        if ($message->role === ChatRole::User) {
            DB::table('chat_messages')->insert([
                'user_id' => $message->user_id, 'role' => 'assistant', 'status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => 'Racing'])
        ->assertSessionHasErrors(['content' => 'Wait for the answer to your last message.']);

    expect(ChatMessage::query()->where('content', 'Racing')->exists())->toBeFalse();
    Queue::assertNothingPushed();
});

it('limits messages per hour', function () {
    config(['llm.limits.chat' => 2]);

    $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => 'One'])->assertSessionHasNoErrors();
    $this->post(route('insights.chat.store'), ['content' => 'Two'])->assertSessionHasNoErrors();
    $this->post(route('insights.chat.store'), ['content' => 'Three'])->assertSessionHasErrors('content');

    expect(session('errors')->first('content'))->toStartWith("You've sent a lot of messages.")
        ->toContain('Try again in')
        ->and(ChatMessage::query()->count())->toBe(4);
});

it('stores a failed answer and retries it', function () {
    $this->fake->failWith(LlmFailure::Timeout);

    $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => 'How was my week?']);

    $answer = ChatMessage::query()->where('role', ChatRole::Assistant->value)->sole();
    expect($answer->status)->toBe(GenerationStatus::Failed)
        ->and($answer->error)->toBe(LlmFailure::Timeout)
        ->and($answer->content)->toBeNull();

    $this->post(route('insights.chat.retry', $answer))
        ->assertRedirect(route('insights.index'))
        ->assertSessionHasNoErrors();

    $answer->refresh();
    expect($answer->status)->toBe(GenerationStatus::Ready)
        ->and($answer->error)->toBeNull()
        ->and($answer->content)->toStartWith('From your logs');

    $this->post(route('insights.chat.retry', $answer))->assertRedirect(route('insights.index'));
    expect($this->fake->calls())->toHaveCount(2)
        ->and($answer->fresh()->updated_at->eq($answer->updated_at))->toBeTrue();

    $theirs = ChatMessage::factory()->for(User::factory()->create())->failed()->create();
    $this->post(route('insights.chat.retry', $theirs))->assertNotFound();
    expect($theirs->fresh()->status)->toBe(GenerationStatus::Failed);
});

it('refuses a retry while another answer is pending without counting it, and limits retries', function () {
    Queue::fake();
    config(['llm.limits.chat' => 1]);
    $failed = ChatMessage::factory()->for($this->user)->failed()->create();
    $pending = ChatMessage::factory()->for($this->user)->pending()->create();

    $this->actingAs($this->user)->post(route('insights.chat.retry', $failed))
        ->assertSessionHasErrors(['answer' => 'Wait for the answer to your last message.']);
    expect($failed->fresh()->status)->toBe(GenerationStatus::Failed);

    // The refused retry did not count: the hour's only retry is still there.
    $pending->delete();

    $this->post(route('insights.chat.retry', $failed))->assertSessionHasNoErrors();
    expect($failed->fresh()->status)->toBe(GenerationStatus::Pending);
    Queue::assertPushed(AnswerChatJob::class, 1);

    // Now it is used up.
    $failed->delete();
    $another = ChatMessage::factory()->for($this->user)->failed()->create();

    $this->post(route('insights.chat.retry', $another))->assertSessionHasErrors('answer');
    expect(session('errors')->first('answer'))->toContain('Try again in')
        ->and($another->fresh()->status)->toBe(GenerationStatus::Failed);
    Queue::assertPushed(AnswerChatJob::class, 1);
});

it('drops a late answer after cancel', function () {
    Queue::fake();
    $kept = ChatMessage::factory()->for($this->user)->create(['content' => 'Earlier question']);

    $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => 'Cancel me']);
    $answer = ChatMessage::query()->where('status', GenerationStatus::Pending->value)->sole();

    $this->delete(route('insights.chat.destroy', $answer))->assertRedirect(route('insights.index'));

    expect(ChatMessage::query()->pluck('id')->all())->toBe([$kept->id]);

    runChatJob($answer->id);

    expect(ChatMessage::query()->count())->toBe(1)
        ->and($this->fake->calls())->toBe([]);

    $this->delete(route('insights.chat.destroy', $kept))->assertNotFound();
    $ready = ChatMessage::factory()->for($this->user)->assistant()->create();
    $this->delete(route('insights.chat.destroy', $ready))->assertNotFound();

    $theirs = ChatMessage::factory()->for(User::factory()->create())->pending()->create();
    $this->delete(route('insights.chat.destroy', $theirs))->assertNotFound();
    expect(ChatMessage::query()->count())->toBe(3);
});

it('never overwrites a row that is no longer pending', function () {
    $answer = ChatMessage::factory()->for($this->user)->pending()->create();
    $copy = ChatMessage::query()->findOrFail($answer->id);

    expect($answer->markFailed(LlmFailure::Timeout))->toBeTrue()
        ->and($copy->markReady('Too late'))->toBeFalse()
        ->and($answer->fresh()->content)->toBeNull()
        ->and($answer->fresh()->status)->toBe(GenerationStatus::Failed);

    runChatJob($answer->id);
    expect($this->fake->calls())->toBe([]);
});

it('fails an answer whose question is gone', function () {
    $answer = ChatMessage::factory()->for($this->user)->pending()->create();

    runChatJob($answer->id);

    expect($answer->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($answer->fresh()->error)->toBe(LlmFailure::Error)
        ->and($this->fake->calls())->toBe([]);
});

it('clears the chat', function () {
    earlierChat($this->user, 4);
    $other = User::factory()->create();
    earlierChat($other, 2);

    $this->actingAs($this->user)->delete(route('insights.chat.clear'))
        ->assertRedirect(route('insights.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Chat cleared.']);

    expect($this->user->chatMessages()->count())->toBe(0)
        ->and($other->chatMessages()->count())->toBe(2);
});

it('reports an answer stuck pending as failed', function () {
    ChatMessage::factory()->for($this->user)->create(['content' => 'Hello?']);
    $answer = ChatMessage::factory()->for($this->user)->pending()->create(['updated_at' => now()->subSeconds(config('insights.chat_stale_after_s') + 1)]);

    $this->actingAs($this->user)->get(route('insights.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('chat.1.id', $answer->id)
            ->where('chat.1.status', 'failed')
            ->where('chat.1.content', null));

    expect($answer->fresh()->error)->toBe(LlmFailure::Timeout);

    $waiting = ChatMessage::factory()->for($this->user)->pending()->create(['updated_at' => now()->subSeconds(149)]);
    app(ChatThread::class)->refresh($this->user, now()->toImmutable());
    expect($waiting->fresh()->status)->toBe(GenerationStatus::Pending);
});

it('marks the answer when the worker gives up on the job', function () {
    $answer = ChatMessage::factory()->for($this->user)->pending()->create();

    (new AnswerChatJob($answer->id))->failed(new RuntimeException('Crashed.'));

    expect($answer->fresh()->error)->toBe(LlmFailure::Error);

    $job = new AnswerChatJob($answer->id);
    expect($job->tries)->toBe(1)
        ->and($job->failOnTimeout)->toBeTrue()
        ->and($job->timeout)->toBe((int) ceil(config('llm.timeout_ms') / 1000) + 20);
});

it('deletes the thread with the account', function () {
    earlierChat($this->user, 3);

    $this->user->delete();

    expect(ChatMessage::query()->count())->toBe(0);
});

it('stores only the cleaned answer text', function () {
    $this->fake->respondWith('{"answer":"**Bold** <b>tag</b>\u0000 done"}');

    $this->actingAs($this->user)->post(route('insights.chat.store'), ['content' => 'Hi']);

    $content = ChatMessage::query()->where('role', 'assistant')->sole()->content;
    expect($content)->not->toContain('**')
        ->and($content)->toContain('<b>tag</b>')
        ->and($content)->not->toContain("\u{0000}");
});
