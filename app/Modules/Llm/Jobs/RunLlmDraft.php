<?php

namespace App\Modules\Llm\Jobs;

use App\Modules\Llm\Enums\LlmDraftStatus;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Events\LlmDraftReady;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Models\LlmDraft;
use App\Modules\Llm\Tasks\EstimateMealFromPhoto;
use App\Modules\Llm\Tasks\EstimateMealFromText;
use App\Modules\Llm\Tasks\ParseServiceReceipt;
use App\Modules\Llm\Tasks\RefineMealEstimate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Runs the model call of one draft and stores the estimate or the failure on it.
 *
 * Carries only the draft id, so failed_jobs never holds user content. One try: the user retries from the page.
 */
class RunLlmDraft implements ShouldQueue
{
    use Queueable;

    /** One try; a retry is the user's choice. */
    public int $tries = 1;

    /**
     * Seconds before the worker kills the job: the longest client timeout an admin may set (150 s) plus 20 s, below
     * DB_QUEUE_RETRY_AFTER (180 s). Fixed, not read from config: a worker may run the job after the timeout changed.
     */
    public int $timeout = 170;

    /** A killed job counts as failed, so failed() marks the draft. */
    public bool $failOnTimeout = true;

    /**
     * Queue the run of a draft.
     */
    public function __construct(public readonly int $draftId) {}

    /**
     * Run the draft's task; nothing happens when the draft is gone or no longer pending. A draft that becomes ready
     * fires LlmDraftReady.
     *
     * Failures land on the draft: an LlmException as its code, anything else reported and stored as Error. The
     * task classes are resolved inside the try, so a missing provider (the client throws Unavailable when resolved)
     * becomes a failed draft rather than a failed job.
     */
    public function handle(): void
    {
        $draft = LlmDraft::query()->find($this->draftId);

        if ($draft === null || $draft->status !== LlmDraftStatus::Pending) {
            return;
        }

        try {
            if ($draft->markReady($this->estimate($draft))) {
                // After the commit of the result: a listener (a background estimate's auto-save) reads it fresh.
                LlmDraftReady::dispatch($draft->id);
            }
        } catch (LlmException $e) {
            $draft->markFailed($e->failure);
        } catch (Throwable $e) {
            report($e);
            $draft->markFailed(LlmFailure::Error);
        }
    }

    /**
     * Mark a draft still pending when the worker gave up on the job (Timeout when killed, else Error).
     */
    public function failed(?Throwable $exception): void
    {
        LlmDraft::query()->find($this->draftId)?->markFailed(
            $exception instanceof TimeoutExceededException ? LlmFailure::Timeout : LlmFailure::Error,
        );
    }

    /**
     * Call the model for the draft's task and return the estimate as an array.
     *
     * @return array<string, mixed>
     *
     * @throws LlmException Error for a task that is never a draft (weekly insight, chat), or the task's failure
     */
    private function estimate(LlmDraft $draft): array
    {
        $user = $draft->user;

        return match ($draft->task) {
            LlmTask::MealText => app(EstimateMealFromText::class)
                ->run($user, (string) $draft->input_text)
                ->toArray(),
            LlmTask::MealPhoto => app(EstimateMealFromPhoto::class)
                ->run($user, (string) $draft->photo_path, $draft->input_text)
                ->toArray(),
            LlmTask::ServiceReceipt => app(ParseServiceReceipt::class)
                ->run($user, (string) $draft->photo_path, $this->services($draft), $this->today($draft))
                ->toArray(),
            LlmTask::RefineMeal => app(RefineMealEstimate::class)
                ->run($user, (string) $draft->input_text, $this->foods($draft))
                ->toArray(),
            LlmTask::WeeklyInsight, LlmTask::Chat => throw LlmException::of(LlmFailure::Error),
        };
    }

    /**
     * The foods a fix starts from: the array entries of the draft context as rows, else none.
     *
     * RefineMealRequest wrote them in this shape; each is rebuilt so a stray value is null rather than sent as is
     * (a blank or non-string name is null), and a row left with no name and no number is dropped.
     *
     * @return list<array{name: ?string, quantity: ?float, unit: ?string, kcal: ?int, protein_g: ?float, carbs_g: ?float, fat_g: ?float}>
     */
    private function foods(LlmDraft $draft): array
    {
        $foods = $draft->context['foods'] ?? [];

        if (! is_array($foods)) {
            return [];
        }

        $rows = [];
        foreach ($foods as $food) {
            if (! is_array($food)) {
                continue;
            }

            $name = $food['name'] ?? null;
            $row = [
                'name' => is_string($name) && trim($name) !== '' ? $name : null,
                'quantity' => self::decimal($food['quantity'] ?? null),
                'unit' => is_string($food['unit'] ?? null) ? $food['unit'] : null,
                'kcal' => self::wholeNumber($food['kcal'] ?? null),
                'protein_g' => self::decimal($food['protein_g'] ?? null),
                'carbs_g' => self::decimal($food['carbs_g'] ?? null),
                'fat_g' => self::decimal($food['fat_g'] ?? null),
            ];

            $numbers = [$row['quantity'], $row['kcal'], $row['protein_g'], $row['carbs_g'], $row['fat_g']];

            if ($row['name'] !== null || array_filter($numbers, fn (float|int|null $n): bool => $n !== null) !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private static function decimal(mixed $value): ?float
    {
        return is_int($value) || is_float($value) ? (float) $value : null;
    }

    /**
     * An int, or a float that is a whole number (jsonb may hand 90 back as 90.0); else null.
     */
    private static function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_float($value) && is_finite($value) && floor($value) === $value ? (int) $value : null;
    }

    /**
     * The receipt's service catalogue from the draft context (key => name).
     *
     * @return array<string, string>
     */
    private function services(LlmDraft $draft): array
    {
        $services = $draft->context['services'] ?? [];

        return is_array($services) ? array_map('strval', $services) : [];
    }

    /**
     * The user's today from the draft context, else today in the user's time zone.
     */
    private function today(LlmDraft $draft): CarbonImmutable
    {
        $today = $draft->context['today'] ?? null;

        return is_string($today)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $today) ?? $draft->user->today()
            : $draft->user->today();
    }
}
