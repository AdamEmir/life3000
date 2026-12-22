<?php

namespace App\Modules\Llm\Tasks;

use App\Models\User;
use App\Modules\Llm\Data\LlmMessage;
use App\Modules\Llm\Data\ReceiptEstimate;
use App\Modules\Llm\Enums\LlmFailure;
use App\Modules\Llm\Enums\LlmTask;
use App\Modules\Llm\Exceptions\LlmException;
use App\Modules\Llm\Services\LlmCaller;
use App\Modules\Llm\Services\PhotoStore;
use Carbon\CarbonImmutable;

/**
 * Reads a vehicle service receipt photo into a draft service record.
 */
class ParseServiceReceipt
{
    public const PROMPT = <<<'TXT'
You read a Malaysian workshop receipt. Answer with JSON only, exactly this shape:
{"serviced_on":"YYYY-MM-DD"|null,"odometer_km":integer|null,"workshop":string|null,"total_cost":number|null,"items":[{"service":key,"description":string,"cost":number|null}],"other":[string]}
Costs are in MYR. For "service" use one of these keys; a line that matches none goes in "other" (or in "items" with its description and a service that is not listed):
TXT;

    public function __construct(private readonly LlmCaller $caller, private readonly PhotoStore $photos) {}

    /**
     * Read a stored receipt photo.
     *
     * @param  array<string, string>  $services  service key => English name
     *
     * @throws LlmException NothingFound when nothing was read, or any client failure
     */
    public function run(?User $user, string $photoPath, array $services, CarbonImmutable $today): ReceiptEstimate
    {
        return $this->runWithDataUrl($user, $this->photos->dataUrl($photoPath), $services, $today);
    }

    /**
     * Read a receipt image given as a data: URL (the smoke command reads local files).
     *
     * @param  array<string, string>  $services  service key => English name
     *
     * @throws LlmException
     */
    public function runWithDataUrl(?User $user, string $dataUrl, array $services, CarbonImmutable $today): ReceiptEstimate
    {
        $list = implode("\n", array_map(
            fn (string $key, string $name): string => "{$key}: {$name}",
            array_keys($services),
            array_values($services),
        ));

        $json = $this->caller->json($user, LlmTask::ServiceReceipt, [
            LlmMessage::system(self::PROMPT."\n".$list."\nToday is ".$today->format('Y-m-d').'.'),
            LlmMessage::user('Read this receipt.', $dataUrl),
        ]);

        $estimate = ReceiptEstimate::fromModelJson(
            $json,
            array_map('strval', array_keys($services)),
            $today,
            __('Also on the receipt:', [], $user?->preferredLocale()),
        );

        return $estimate->isEmpty() ? throw LlmException::of(LlmFailure::NothingFound) : $estimate;
    }
}
