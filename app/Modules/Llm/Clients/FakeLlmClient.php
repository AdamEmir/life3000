<?php

namespace App\Modules\Llm\Clients;

use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Data\LlmOptions;
use App\Modules\Llm\Data\LlmResponse;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;

/**
 * Canned answers for local development and tests; never touches the network.
 *
 * Queue one-off answers with respondWith() / failWith(); a user message containing "[fail]" fails for manual QA.
 */
final class FakeLlmClient implements LlmClient
{
    /** @var list<LlmResponse|LlmFailure> */
    private array $queue = [];

    /** @var list<array{messages: list<LlmMessage>, options: LlmOptions}> */
    private array $calls = [];

    /**
     * Queue the next answer.
     */
    public function respondWith(string $content, int $tokensIn = 100, int $tokensOut = 200, string $model = 'fake'): self
    {
        $this->queue[] = new LlmResponse($content, $model, $tokensIn, $tokensOut);

        return $this;
    }

    /**
     * Queue the next call to fail.
     */
    public function failWith(LlmFailure $failure): self
    {
        $this->queue[] = $failure;

        return $this;
    }

    /**
     * Every call made so far, oldest first.
     *
     * @return list<array{messages: list<LlmMessage>, options: LlmOptions}>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    /**
     * Answer from the queue, else fail on "[fail]", else with the task's canned answer.
     *
     * @param  list<LlmMessage>  $messages
     *
     * @throws LlmException
     */
    public function chat(array $messages, LlmOptions $options): LlmResponse
    {
        $this->calls[] = ['messages' => $messages, 'options' => $options];

        usleep(max(0, (int) config('llm.fake_delay_ms')) * 1000);

        $next = array_shift($this->queue);

        if ($next instanceof LlmFailure) {
            throw LlmException::of($next);
        }

        if ($next instanceof LlmResponse) {
            return $next;
        }

        foreach ($messages as $message) {
            if ($message->role === 'user' && str_contains($message->text, '[fail]')) {
                throw LlmException::of(LlmFailure::Unavailable);
            }
        }

        return new LlmResponse($this->canned($options->task), 'fake', 100, 200);
    }

    /**
     * The canned JSON for a task.
     */
    private function canned(LlmTask $task): string
    {
        return match ($task) {
            LlmTask::MealText => '{"foods":[{"name":"Roti canai","quantity":2,"unit":"piece","kcal":620,"protein_g":12,"carbs_g":80,"fat_g":26,"confidence":0.8},{"name":"Teh tarik","quantity":1,"unit":"cup","kcal":180,"protein_g":4,"carbs_g":30,"fat_g":5,"confidence":0.7}]}',
            LlmTask::MealPhoto => '{"foods":[{"name":"Nasi lemak","quantity":1,"unit":"plate","kcal":650,"protein_g":18,"carbs_g":80,"fat_g":28,"confidence":0.6},{"name":"Fried egg","quantity":1,"unit":"piece","kcal":90,"protein_g":6,"carbs_g":0.5,"fat_g":7,"confidence":0.5}]}',
            LlmTask::ServiceReceipt => json_encode([
                'serviced_on' => now('Asia/Kuala_Lumpur')->toDateString(),
                'odometer_km' => 52340,
                'workshop' => 'Bengkel Ah Seng',
                'total_cost' => 185,
                'items' => [['service' => 'engine_oil', 'cost' => 120], ['service' => 'oil_filter', 'cost' => 25]],
                'other' => ['Labour 40.00'],
            ], JSON_THROW_ON_ERROR),
        };
    }
}
