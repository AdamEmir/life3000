<?php

namespace App\Modules\Llm\Console;

use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Models\LlmRequest;
use App\Modules\Llm\Tasks\EstimateMealFromPhoto;
use App\Modules\Llm\Tasks\EstimateMealFromText;
use App\Modules\Llm\Tasks\ParseServiceReceipt;
use App\Modules\Vehicles\Models\ServiceType;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Manual check of the real LLM provider. Never run in CI; prints no URL, credential or request body.
 */
class LlmSmokeCommand extends Command
{
    protected $signature = 'llm:smoke {--text= : Describe a meal} {--photo= : Path of a meal photo} {--receipt= : Path of a service receipt photo}';

    protected $description = 'Run the LLM tasks once against the configured provider';

    /**
     * Run each task that was asked for and print the result.
     */
    public function handle(): int
    {
        if (config('llm.driver') !== 'openai') {
            $this->error('No LLM provider configured. Set OLLAMA_BASE_URL first.');

            return self::FAILURE;
        }

        $status = self::SUCCESS;

        if (is_string($text = $this->option('text')) && $text !== '') {
            $status |= $this->step('meal_text', fn () => app(EstimateMealFromText::class)->run(null, $text)->toArray());
        }

        if (is_string($photo = $this->option('photo')) && $photo !== '') {
            $status |= $this->step('meal_photo', fn () => app(EstimateMealFromPhoto::class)
                ->runWithDataUrl(null, $this->dataUrl($photo))->toArray());
        }

        if (is_string($receipt = $this->option('receipt')) && $receipt !== '') {
            $status |= $this->step('service_receipt', fn () => app(ParseServiceReceipt::class)
                ->runWithDataUrl(null, $this->dataUrl($receipt), $this->services(), CarbonImmutable::today())->toArray());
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
