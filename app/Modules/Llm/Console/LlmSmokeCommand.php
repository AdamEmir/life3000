<?php

namespace App\Modules\Llm\Console;

use App\Models\User;
use App\Modules\Admin\Settings\AiSettings;
use App\Modules\Insights\Services\InsightContext;
use App\Modules\Llm\Data\FoodEstimate;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Data\LlmOptions;
use App\Modules\Llm\Data\MealEstimate;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Models\LlmRequest;
use App\Modules\Llm\Tasks\AnswerChat;
use App\Modules\Llm\Tasks\EstimateMealFromPhoto;
use App\Modules\Llm\Tasks\EstimateMealFromText;
use App\Modules\Llm\Tasks\GenerateWeeklyInsight;
use App\Modules\Llm\Tasks\ParseServiceReceipt;
use App\Modules\Llm\Tasks\RefineMealEstimate;
use App\Modules\Vehicles\Models\ServiceType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;

/**
 * Manual check of the real LLM provider. Never run in CI; prints no URL, credential or request body.
 *
 * --insight and --chat read the logs of the --user given; nothing is stored but the llm_requests rows.
 */
class LlmSmokeCommand extends Command
{
    protected $signature = 'llm:smoke {--text= : Describe a meal} {--fix= : A correction applied to the --text estimate} {--photo= : Path of a meal photo} {--receipt= : Path of a service receipt photo} {--insight : Write a weekly insight for --user} {--chat= : Ask the chat a question for --user} {--user= : User id for --insight and --chat} {--effort= : Thinking level for this run: low, medium, high, xhigh or default}';

    protected $description = 'Run the LLM tasks once against the configured provider';

    /**
     * Run each task that was asked for and print the result.
     */
    public function handle(): int
    {
        $text = is_string($this->option('text')) ? $this->option('text') : '';
        $fix = is_string($this->option('fix')) ? $this->option('fix') : '';

        if ($fix !== '' && $text === '') {
            $this->error('--fix needs --text.');

            return self::FAILURE;
        }

        $insight = (bool) $this->option('insight');
        $question = is_string($this->option('chat')) ? $this->option('chat') : '';
        $user = null;

        if ($insight || $question !== '') {
            $id = filter_var($this->option('user'), FILTER_VALIDATE_INT);
            $user = $id === false ? null : User::query()->find($id);

            if ($user === null) {
                $this->error('--insight and --chat need --user=<id> of an existing user.');

                return self::FAILURE;
            }
        }

        if (config('llm.driver') !== 'openai') {
            $this->error(config('llm.driver') === null && app(AiSettings::class)->envDriverSet()
                ? 'AI is turned off on the admin AI settings page.'
                : 'No LLM provider configured. Set OLLAMA_BASE_URL first.');

            return self::FAILURE;
        }

        // --effort overrides LLM_REASONING_EFFORT for this run only, so the levels can be compared.
        $effort = $this->option('effort');

        if (is_string($effort) && $effort !== '') {
            if ($effort !== 'default' && LlmOptions::reasoningEffort($effort) === null) {
                $this->error('--effort must be low, medium, high, xhigh or default.');

                return self::FAILURE;
            }

            config(['llm.reasoning_effort' => $effort === 'default' ? null : LlmOptions::reasoningEffort($effort)]);
        }

        $this->line('Reasoning effort: '.(LlmOptions::reasoningEffort(config('llm.reasoning_effort')) ?? 'model default'));

        $status = self::SUCCESS;

        if ($text !== '') {
            $estimate = null;
            $status |= $this->step('meal_text', function () use ($text, &$estimate): array {
                $estimate = app(EstimateMealFromText::class)->run(null, $text);

                return $estimate->toArray();
            });

            if ($fix !== '' && $estimate instanceof MealEstimate) {
                $foods = $this->rows($estimate);
                $status |= $this->step('refine_meal', fn () => app(RefineMealEstimate::class)->run(null, $fix, $foods)->toArray());
            }
        }

        if (is_string($photo = $this->option('photo')) && $photo !== '') {
            $status |= $this->step('meal_photo', fn () => app(EstimateMealFromPhoto::class)
                ->runWithDataUrl(null, $this->dataUrl($photo))->toArray());
        }

        if (is_string($receipt = $this->option('receipt')) && $receipt !== '') {
            $status |= $this->step('service_receipt', fn () => app(ParseServiceReceipt::class)
                ->runWithDataUrl(null, $this->dataUrl($receipt), $this->services(), CarbonImmutable::today())->toArray());
        }

        if ($insight) {
            $status |= $this->step('weekly_insight', fn () => app(GenerateWeeklyInsight::class)->run(
                $user,
                app(InsightContext::class)->forWeek($user, $user->today()->startOfWeek(CarbonInterface::MONDAY)->subWeek()),
                (string) $user->locale,
            )->toArray());
        }

        if ($question !== '') {
            $status |= $this->step('chat', fn () => ['answer' => app(AnswerChat::class)->run(
                $user,
                app(InsightContext::class)->forChat($user, $user->today()),
                [LlmMessage::user($question)],
                (string) $user->locale,
            )->text]);
        }

        return $status;
    }

    /**
     * Run one task and print its task, model, time, tokens and result.
     *
     * @param  callable(): array<string, mixed>  $run
     */
    private function step(string $task, callable $run): int
    {
        $this->line("Task: {$task}");

        try {
            $result = $run();
        } catch (LlmException $e) {
            $this->error('Failed: '.$e->failure->value);

            return self::FAILURE;
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $row = LlmRequest::query()->where('task', $task)->latest('id')->first();

        if ($row !== null) {
            $this->line("Model: {$row->model}");
            $this->line("Time: {$row->ms} ms");
            $this->line('Tokens: '.($row->tokens_in ?? '?').' in, '.($row->tokens_out ?? '?').' out');
        }

        $this->line((string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }

    /**
     * The foods of an estimate as the rows a fix starts from.
     *
     * @return list<array{name: ?string, quantity: ?float, unit: ?string, kcal: ?int, protein_g: ?float, carbs_g: ?float, fat_g: ?float}>
     */
    private function rows(MealEstimate $estimate): array
    {
        return array_map(fn (FoodEstimate $food): array => [
            'name' => $food->name,
            'quantity' => $food->quantity,
            'unit' => $food->unit,
            'kcal' => $food->kcal,
            'protein_g' => $food->proteinG,
            'carbs_g' => $food->carbsG,
            'fat_g' => $food->fatG,
        ], $estimate->foods);
    }

    /**
     * A local image file as a data: URL.
     */
    private function dataUrl(string $path): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new \InvalidArgumentException('Cannot read the photo file.');
        }

        $mime = mime_content_type($path) ?: 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }

    /**
     * The catalogue service types, key => English name.
     *
     * @return array<string, string>
     */
    private function services(): array
    {
        return ServiceType::catalogue()->orderBy('id')->pluck('name', 'key')->all();
    }
}
