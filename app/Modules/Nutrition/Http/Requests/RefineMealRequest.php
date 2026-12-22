<?php

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Llm\Services\LlmDrafts;
use App\Support\NumberInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a typed correction and the meal's current food rows sent for Fix with AI.
 *
 * The rows are sent as the user sees them, half-typed numbers included: a number that cannot be read or is outside
 * the Save ranges becomes null (unknown) instead of a 422. A row may have no name yet; the model suggests one.
 */
class RefineMealRequest extends FormRequest
{
    /** The Save range of each number, as [min, max]. */
    private const array RANGES = [
        'quantity' => [0.01, 10000],
        'kcal' => [0, 5000],
        'protein_g' => [0, 1000],
        'carbs_g' => [0, 1000],
        'fat_g' => [0, 1000],
    ];

    /**
     * Only offered while an AI provider is configured.
     */
    public function authorize(): bool
    {
        return app(LlmDrafts::class)->available();
    }

    /**
     * Without a provider the endpoint does not exist: 404, before any validation.
     */
    protected function failedAuthorization(): never
    {
        abort(404);
    }

    /**
     * Collapse whitespace in the correction and the food names (a blank name is null); read each number, null when
     * unreadable or out of range.
     */
    protected function prepareForValidation(): void
    {
        $correction = $this->input('correction');
        if (is_string($correction)) {
            $this->merge(['correction' => self::collapse($correction)]);
        }

        $foods = $this->input('foods');
        if (! is_array($foods)) {
            return;
        }

        foreach ($foods as $i => $food) {
            if (! is_array($food)) {
                continue;
            }

            if (is_string($food['name'] ?? null)) {
                $name = self::collapse($food['name']);
                $foods[$i]['name'] = $name === '' ? null : $name;
            }

            foreach (self::RANGES as $field => [$min, $max]) {
                $foods[$i][$field] = self::number($food[$field] ?? null, $field === 'kcal', $min, $max);
            }
        }

        $this->merge(['foods' => $foods]);
    }

    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'correction' => ['required', 'string', 'min:2', 'max:500'],
            'foods' => ['present', 'array', 'max:30'],
            'foods.*' => ['array'],
            'foods.*.name' => ['nullable', 'string', 'max:120'],
            'foods.*.unit' => ['nullable', 'string', 'max:20'],
            'foods.*.quantity' => ['nullable', 'numeric'],
            'foods.*.kcal' => ['nullable', 'numeric'],
            'foods.*.protein_g' => ['nullable', 'numeric'],
            'foods.*.carbs_g' => ['nullable', 'numeric'],
            'foods.*.fat_g' => ['nullable', 'numeric'],
        ];
    }

    /**
     * The validated correction.
     */
    public function correction(): string
    {
        return (string) $this->validated('correction');
    }

    /**
     * The validated rows, in the shape RefineMealEstimate sends to the model; a blank unit is null.
     *
     * A row with neither a name nor any number is left out, so the model never gets an empty food.
     *
     * @return list<array{name: ?string, quantity: ?float, unit: ?string, kcal: ?int, protein_g: ?float, carbs_g: ?float, fat_g: ?float}>
     */
    public function foods(): array
    {
        /** @var list<array<string, mixed>> $foods */
        $foods = array_values((array) $this->validated('foods'));

        $rows = [];
        foreach ($foods as $food) {
            $row = [
                'name' => is_string($food['name'] ?? null) ? $food['name'] : null,
                'quantity' => self::decimalOrNull($food['quantity'] ?? null),
                'unit' => is_string($food['unit'] ?? null) && trim($food['unit']) !== '' ? trim($food['unit']) : null,
                'kcal' => is_numeric($food['kcal'] ?? null) ? (int) $food['kcal'] : null,
                'protein_g' => self::decimalOrNull($food['protein_g'] ?? null),
                'carbs_g' => self::decimalOrNull($food['carbs_g'] ?? null),
                'fat_g' => self::decimalOrNull($food['fat_g'] ?? null),
            ];

            if ($row['name'] !== null || array_filter(self::numbers($row), fn (mixed $n): bool => $n !== null) !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * The numbers of a row.
     *
     * @param  array<string, mixed>  $row
     * @return list<mixed>
     */
    private static function numbers(array $row): array
    {
        return array_map(fn (string $field): mixed => $row[$field] ?? null, array_keys(self::RANGES));
    }

    private static function collapse(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * A typed number as a float (kcal a rounded int); null when unreadable, not finite or outside [min, max].
     */
    private static function number(mixed $value, bool $integer, float|int $min, float|int $max): float|int|null
    {
        if (is_string($value)) {
            $value = $integer ? NumberInput::integer($value) : NumberInput::decimal($value);
        }

        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        if (! is_finite($number) || $number < $min || $number > $max) {
            return null;
        }

        return $integer ? (int) round($number) : $number;
    }

    private static function decimalOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
