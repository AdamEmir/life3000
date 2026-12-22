<?php

namespace App\Modules\Llm\Data;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * What the model read off a service receipt; out-of-range values are left blank rather than clamped.
 */
final readonly class ReceiptEstimate
{
    /**
     * @param  string|null  $servicedOn  Y-m-d
     * @param  int|null  $odometerKm  0–2,000,000
     * @param  string|null  $workshop  At most 100 characters
     * @param  float|null  $totalCost  0–100,000 MYR
     * @param  string|null  $notes  Lines that match no catalogue service, at most 1,000 characters
     * @param  list<ReceiptItemEstimate>  $items  Distinct catalogue services, at most 20
     */
    public function __construct(
        public ?string $servicedOn,
        public ?int $odometerKm,
        public ?string $workshop,
        public ?float $totalCost,
        public ?string $notes,
        public array $items,
    ) {}

    /**
     * Read and validate the model's JSON answer.
     *
     * @param  array<string, mixed>  $json
     * @param  list<string>  $serviceKeys  The catalogue service keys the items may use
     * @param  string  $otherPrefix  Leads the notes, e.g. "Also on the receipt:"
     */
    public static function fromModelJson(array $json, array $serviceKeys, CarbonImmutable $today, string $otherPrefix): self
    {
        $odometer = NumberReader::read($json['odometer_km'] ?? null);
        $odometer = $odometer !== null && $odometer >= 0 && $odometer <= 2000000 ? (int) round($odometer) : null;

        [$items, $extras] = self::items($json['items'] ?? null, $serviceKeys);

        foreach (is_array($json['other'] ?? null) ? $json['other'] : [] as $other) {
            $text = NumberReader::text($other, 1000);

            if ($text !== null) {
                $extras[] = $text;
            }
        }

        return new self(
            self::date($json['serviced_on'] ?? null, $today),
            $odometer,
            NumberReader::text($json['workshop'] ?? null, 100),
            self::cost($json['total_cost'] ?? null),
            $extras === [] ? null : mb_substr($otherPrefix.' '.implode(', ', $extras), 0, 1000),
            $items,
        );
    }

    /**
     * True when nothing was read at all.
     */
    public function isEmpty(): bool
    {
        return $this->servicedOn === null && $this->odometerKm === null && $this->workshop === null
            && $this->totalCost === null && $this->notes === null && $this->items === [];
    }

    /**
     * The estimate as a plain array.
     *
     * @return array{servicedOn: ?string, odometerKm: ?int, workshop: ?string, totalCost: ?float, notes: ?string, items: list<array{serviceKey: string, cost: ?float}>}
     */
    public function toArray(): array
    {
        return [
            'servicedOn' => $this->servicedOn,
            'odometerKm' => $this->odometerKm,
            'workshop' => $this->workshop,
            'totalCost' => $this->totalCost,
            'notes' => $this->notes,
            'items' => array_map(
                fn (ReceiptItemEstimate $item): array => ['serviceKey' => $item->serviceKey, 'cost' => $item->cost],
                $this->items,
            ),
        ];
    }

    /**
     * A Y-m-d date that really exists, from 2000-01-01 to today.
     */
    private static function date(mixed $value, CarbonImmutable $today): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (InvalidFormatException) {
            return null;
        }

        if ($date?->format('Y-m-d') !== $value) {
            return null;
        }

        return $value >= '2000-01-01' && $value <= $today->format('Y-m-d') ? $value : null;
    }

    /**
     * A cost within 0–100,000 to 2 dp, else null.
     */
    private static function cost(mixed $value): ?float
    {
        $cost = NumberReader::read($value);

        return $cost !== null && $cost >= 0 && $cost <= 100000 ? round($cost, 2) : null;
    }

    /**
     * Split the model's items into catalogue items (first of each key wins) and extra descriptions for the notes.
     *
     * @param  list<string>  $serviceKeys
     * @return array{0: list<ReceiptItemEstimate>, 1: list<string>}
     */
    private static function items(mixed $raw, array $serviceKeys): array
    {
        $items = [];
        $taken = [];
        $extras = [];

        foreach (is_array($raw) ? $raw : [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $service = $entry['service'] ?? null;

            if (is_string($service) && in_array($service, $serviceKeys, true)) {
                if (! isset($taken[$service]) && count($items) < 20) {
                    $taken[$service] = true;
                    $items[] = new ReceiptItemEstimate($service, self::cost($entry['cost'] ?? null));
                }

                continue;
            }

            $text = NumberReader::text($entry['description'] ?? null, 1000) ?? NumberReader::text($service, 1000);

            if ($text !== null) {
                $extras[] = $text;
            }
        }

        return [$items, $extras];
    }
}
