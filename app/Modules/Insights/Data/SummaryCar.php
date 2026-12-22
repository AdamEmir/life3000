<?php

namespace App\Modules\Insights\Data;

use JsonSerializable;

/**
 * A car and its next due service in a summary.
 */
final readonly class SummaryCar implements JsonSerializable
{
    /**
     * @param  string  $name  Car name, at most 40 characters
     * @param  string  $service  Service name in the user's language, at most 40 characters
     * @param  string  $status  overdue, due_soon, ok or unknown
     * @param  string|null  $dueOn  Y-m-d by which it is due
     * @param  int|null  $dueKm  Odometer at which it is due
     */
    public function __construct(
        public string $name,
        public string $service,
        public string $status,
        public ?string $dueOn,
        public ?int $dueKm,
    ) {}

    /**
     * The prompt shape: snake_case keys.
     *
     * @return array{name: string, service: string, status: string, due_on: string|null, due_km: int|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'service' => $this->service,
            'status' => $this->status,
            'due_on' => $this->dueOn,
            'due_km' => $this->dueKm,
        ];
    }
}
