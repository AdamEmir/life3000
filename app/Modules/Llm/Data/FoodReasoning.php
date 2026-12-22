<?php

namespace App\Modules\Llm\Data;

/**
 * The portion the model assumed for a food and one line on how each number was reached.
 *
 * Text is cut to length, never rejected; a food with no portion and no lines has no reasoning (null).
 */
final readonly class FoodReasoning
{
    public const LINE_MAX = 200;

    public const PORTION_MAX = 120;

    /**
     * @param  string|null  $portion  The amount assumed, at most 120 characters
     * @param  string|null  $kcal  How the kcal was reached, at most 200 characters
     * @param  string|null  $protein  How the protein was reached, at most 200 characters
     * @param  string|null  $carbs  How the carbs were reached, at most 200 characters
     * @param  string|null  $fat  How the fat was reached, at most 200 characters
     * @param  float  $scale  Portion multiplier the user applied, 0.01–100
     */
    public function __construct(
        public ?string $portion,
        public ?string $kcal,
        public ?string $protein,
        public ?string $carbs,
        public ?string $fat,
        public float $scale = 1.0,
    ) {}

    /**
     * Read `portion` and `reasoning.{kcal,protein,carbs,fat}` from one model entry; null when nothing usable.
     *
     * @param  array<mixed>  $entry
     */
    public static function fromModelEntry(array $entry): ?self
    {
        $lines = is_array($entry['reasoning'] ?? null) ? $entry['reasoning'] : [];

        return self::make(
            $entry['portion'] ?? null,
            $lines['kcal'] ?? null,
            $lines['protein'] ?? null,
            $lines['carbs'] ?? null,
            $lines['fat'] ?? null,
            1.0,
        );
    }

    /**
     * Read validated Save input or a stored row; null for anything but an array or when nothing usable.
     */
    public static function fromArray(mixed $value): ?self
    {
        if (! is_array($value)) {
            return null;
        }

        $scale = NumberReader::read($value['scale'] ?? null);

        return self::make(
            $value['portion'] ?? null,
            $value['kcal'] ?? null,
            $value['protein'] ?? null,
            $value['carbs'] ?? null,
            $value['fat'] ?? null,
            $scale === null ? 1.0 : round(min(100.0, max(0.01, $scale)), 4),
        );
    }

    /**
     * The reasoning as a plain array.
     *
     * @return array{portion: ?string, kcal: ?string, protein: ?string, carbs: ?string, fat: ?string, scale: float}
     */
    public function toArray(): array
    {
        return [
            'portion' => $this->portion,
            'kcal' => $this->kcal,
            'protein' => $this->protein,
            'carbs' => $this->carbs,
            'fat' => $this->fat,
            'scale' => $this->scale,
        ];
    }

    private static function make(mixed $portion, mixed $kcal, mixed $protein, mixed $carbs, mixed $fat, float $scale): ?self
    {
        $portion = self::text($portion, self::PORTION_MAX);
        $kcal = self::text($kcal, self::LINE_MAX);
        $protein = self::text($protein, self::LINE_MAX);
        $carbs = self::text($carbs, self::LINE_MAX);
        $fat = self::text($fat, self::LINE_MAX);

        if ($portion === null && $kcal === null && $protein === null && $carbs === null && $fat === null) {
            return null;
        }

        return new self($portion, $kcal, $protein, $carbs, $fat, $scale);
    }

    /**
     * Control characters become spaces, then whitespace is collapsed and the text cut.
     */
    private static function text(mixed $value, int $max): ?string
    {
        return NumberReader::text(is_string($value) ? preg_replace('/\p{Cc}/u', ' ', $value) : $value, $max);
    }
}
