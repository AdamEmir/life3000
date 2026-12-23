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
 * Queue one-off answers with respondWith() / failWith(); a newest user message containing "[fail]" fails for manual
 * QA (only the newest, so an old chat message does not fail every later answer).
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
     * Answer from the queue, else fail on "[fail]" in the newest user message, else with the task's canned answer.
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

        $users = array_filter($messages, fn (LlmMessage $message): bool => $message->role === 'user');
        $newest = end($users);

        if ($newest !== false && str_contains($newest->text, '[fail]')) {
            throw LlmException::of(LlmFailure::Unavailable);
        }

        return new LlmResponse($this->canned($options->task), 'fake', 100, 200);
    }

    /**
     * The canned JSON for a task.
     */
    private function canned(LlmTask $task): string
    {
        return match ($task) {
            LlmTask::MealText => '{"foods":[{"name":"Roti canai","quantity":2,"unit":"piece","kcal":620,"protein_g":12,"carbs_g":80,"fat_g":26,"grams":200,"sugar_g":3,"added_sugar_g":1,"fibre_g":2,"sodium_mg":700,"confidence":0.8,"portion":"2 pieces, about 200 g","reasoning":{"kcal":"About 310 kcal a piece, cooked with oil and ghee.","protein":"Wheat flour dough, about 6 g a piece.","carbs":"Mostly flour, about 40 g a piece.","fat":"Oil and ghee in the dough and on the griddle.","sugar":"A little from the sauce.","added_sugar":"Some added in cooking.","fibre":"A little from the plants in it.","sodium":"Salt and sauces."}},{"name":"Teh tarik","quantity":1,"unit":"cup","kcal":180,"protein_g":4,"carbs_g":30,"fat_g":5,"confidence":0.7}]}',
            LlmTask::MealPhoto => '{"foods":[{"name":"Nasi lemak","quantity":1,"unit":"plate","kcal":650,"protein_g":18,"carbs_g":80,"fat_g":28,"grams":350,"sugar_g":6,"added_sugar_g":3,"fibre_g":4,"sodium_mg":900,"confidence":0.6,"portion":"1 plate, about 350 g","reasoning":{"kcal":"Coconut rice, sambal, anchovies and peanuts.","protein":"Anchovies, peanuts and a little from the rice.","carbs":"Mostly the rice, about 1.5 cups.","fat":"Coconut milk in the rice and oil in the sambal.","sugar":"A little from the sauce.","added_sugar":"Some added in cooking.","fibre":"A little from the plants in it.","sodium":"Salt and sauces."}},{"name":"Fried egg","quantity":1,"unit":"piece","kcal":90,"protein_g":6,"carbs_g":0.5,"fat_g":7,"confidence":0.5,"portion":"1 egg fried in oil","reasoning":{"kcal":"One egg plus about a teaspoon of oil.","protein":"About 6 g in one egg.","carbs":"Almost none in an egg.","fat":"The yolk and the frying oil."}}]}',
            LlmTask::RefineMeal => '{"foods":[{"name":"Nasi lemak","quantity":1,"unit":"plate","kcal":480,"protein_g":12,"carbs_g":48,"fat_g":24,"confidence":0.6,"portion":"1 plate with half the rice, about 250 g","reasoning":{"kcal":"Half the rice and no egg.","protein":"Anchovies, peanuts and a little from the rice.","carbs":"Mostly the rice, now about 3/4 cup.","fat":"Coconut milk in the rice and oil in the sambal."}}]}',
            LlmTask::ServiceReceipt => json_encode([
                'serviced_on' => now('Asia/Kuala_Lumpur')->toDateString(),
                'odometer_km' => 52340,
                'workshop' => 'Bengkel Ah Seng',
                'total_cost' => 185,
                'items' => [['service' => 'engine_oil', 'cost' => 120], ['service' => 'oil_filter', 'cost' => 25]],
                'other' => ['Labour 40.00'],
            ], JSON_THROW_ON_ERROR),
            LlmTask::WeeklyInsight => '{"headline":"Protein was short on most days, and your weight trend kept going down.","observations":[{"area":"food","text":"You logged food on 5 of 7 days and averaged 1,850 kcal, close to your 2,000 kcal target."},{"area":"food","text":"Protein averaged 82 g a day, under your 120 g target on 4 of the 5 logged days."},{"area":"weight","text":"Your 7-day average fell 0.4 kg this week, a steady pace."}],"suggestion":"Add a protein food to breakfast, like eggs or tofu, on at least 4 days next week."}',
            LlmTask::Chat => '{"answer":"From your logs, protein averaged about 82 g a day over the last 30 days, under your 120 g target.\n\n- Add eggs or tofu to breakfast\n- Pick grilled chicken or fish at lunch"}',
        };
    }
}
