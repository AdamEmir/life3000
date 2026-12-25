<?php

namespace App\Modules\Insights\Data;

use JsonSerializable;

/**
 * The privacy-safe summary of one week that the weekly insight is written from (numbers, dates, targets and
 * service statuses only). It reaches the model as JSON, with the snake_case keys of jsonSerialize().
 */
final readonly class WeekSummary implements JsonSerializable
{
    /**
     * @param  string  $from  Y-m-d of the Monday the week starts on
     * @param  string  $to  Y-m-d of the Sunday it ends on
     * @param  SummaryTargets|null  $targets  null without a body profile
     * @param  list<SummaryDay>  $days  Monday to Sunday
     * @param  SummaryPreviousWeeks  $previousWeeks  Food averages over the four weeks before
     * @param  SummaryWeight  $weight  The week's weigh-ins and trend
     * @param  SummaryMeasurements  $measurements  Latest tape measurements and the waist-to-height ratio
     * @param  list<SummaryCar>  $cars  Each car's next due service
     */
    public function __construct(
        public string $from,
        public string $to,
        public ?SummaryTargets $targets,
        public array $days,
        public SummaryPreviousWeeks $previousWeeks,
        public SummaryWeight $weight,
        public SummaryMeasurements $measurements,
        public array $cars,
    ) {}

    /**
     * The prompt shape: snake_case keys, nested parts serialised by their own jsonSerialize().
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'week' => ['from' => $this->from, 'to' => $this->to],
            'targets' => $this->targets,
            'days' => $this->days,
            'previous_4_weeks' => $this->previousWeeks,
            'weight' => $this->weight,
            'measurements' => $this->measurements,
            'cars' => $this->cars,
        ];
    }
}
