<?php

namespace App\Modules\Insights\Data;

use JsonSerializable;

/**
 * The privacy-safe summary of the user's logs that the chat answers from (numbers, dates, targets and service
 * statuses only). It reaches the model as JSON, with the snake_case keys of jsonSerialize().
 */
final readonly class ChatSummary implements JsonSerializable
{
    /**
     * @param  string  $today  Y-m-d of the user's local today
     * @param  SummaryTargets|null  $targets  null without a body profile
     * @param  list<SummaryFoodDay>  $foodLast30Days  Days with food in the last 30 days, oldest first
     * @param  int  $daysWithoutFood  Days of the 30 with no meal logged
     * @param  list<SummaryWeeklyWeight>  $weightWeeklyAvg  Mean weight per week over 12 weeks, weeks without a weight left out
     * @param  SummaryWeighIn|null  $latestWeight  Last weight up to today; null without any
     * @param  float|null  $goalKg  The profile's goal weight; null when not set
     * @param  list<SummaryCar>  $cars  Each car's next due service
     */
    public function __construct(
        public string $today,
        public ?SummaryTargets $targets,
        public array $foodLast30Days,
        public int $daysWithoutFood,
        public array $weightWeeklyAvg,
        public ?SummaryWeighIn $latestWeight,
        public ?float $goalKg,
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
            'today' => $this->today,
            'targets' => $this->targets,
            'food_last_30_days' => $this->foodLast30Days,
            'days_without_food' => $this->daysWithoutFood,
            'weight_weekly_avg' => $this->weightWeeklyAvg,
            'latest_weight' => $this->latestWeight,
            'goal_kg' => $this->goalKg,
            'cars' => $this->cars,
        ];
    }
}
