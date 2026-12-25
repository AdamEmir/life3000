<?php

namespace App\Modules\Llm\Data;

/**
 * The portion the model assumed for a food (in words and as grams) and one line on how each number was reached.
 *
 * Text is cut to length, never rejected; a food with no portion, no grams and no lines has no reasoning (null).
 */
final readonly class FoodReasoning
{
    public const LINE_MAX = 200;

    public const PORTION_MAX = 120;

    /** The lines, by key as stored and posted; the model writes added sugar as `added_sugar`. */
    private const array LINES = ['kcal', 'protein', 'carbs', 'fat', 'sugar', 'addedSugar', 'fibre', 'sodium'];

    /**
     * @param  string|null  $portion  The amount assumed, at most 120 characters
     * @param  int|null  $grams  The serving size the model assumed, 1–10,000 g (its suggestion; the user does not type it)
     * @param  string|null  $kcal  How the kcal was reached, at most 200 characters
     * @param  string|null  $protein  How the protein was reached, at most 200 characters
     * @param  string|null  $carbs  How the carbs were reached, at most 200 characters
     * @param  string|null  $fat  How the fat was reached, at most 200 characters
     * @param  string|null  $sugar  How the total sugar was reached, at most 200 characters
     * @param  string|null  $addedSugar  How the added sugar was reached, at most 200 characters
     * @param  string|null  $fibre  How the fibre was reached, at most 200 characters
     * @param  string|null  $sodium  How the sodium was reached, at most 200 characters
     * @param  float  $scale  Portion multiplier the user applied, 0.01–100
     */
    public function __construct(
        public ?string $portion,
        public ?int $grams,
        public ?string $kcal,
        public ?string $protein,
        public ?string $carbs,
        public ?string $fat,
        public ?string $sugar = null,
        public ?string $addedSugar = null,
        public ?string $fibre = null,
        public ?string $sodium = null,
        public float $scale = 1.0,
    ) {}

    /**
     * Read `portion`, `grams` and `reasoning.{kcal,protein,carbs,fat,sugar,added_sugar,fibre,sodium}` from one model
     * entry; null when nothing usable.
     *
     * @param  array<mixed>  $entry
     */
    public static function fromModelEntry(array $entry): ?self
    {
        $lines = is_array($entry['reasoning'] ?? null) ? $entry['reasoning'] : [];
        $lines['addedSugar'] = $lines['added_sugar'] ?? $lines['addedSugar'] ?? null;

        return self::make($entry['portion'] ?? null, $entry['grams'] ?? null, $lines, 1.0);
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
            $value['grams'] ?? null,
            $value,
            $scale === null ? 1.0 : round(min(100.0, max(0.01, $scale)), 4),
        );
    }

    /**
     * The reasoning as a plain array.
     *
     * @return array{portion: ?string, grams: ?int, kcal: ?string, protein: ?string, carbs: ?string, fat: ?string, sugar: ?string, addedSugar: ?string, fibre: ?string, sodium: ?string, scale: float}
     */
    public function toArray(): array
    {
        return [
            'portion' => $this->portion,
            'grams' => $this->grams,
            'kcal' => $this->kcal,
            'protein' => $this->protein,
            'carbs' => $this->carbs,
            'fat' => $this->fat,
            'sugar' => $this->sugar,
            'addedSugar' => $this->addedSugar,
            'fibre' => $this->fibre,
            'sodium' => $this->sodium,
            'scale' => $this->scale,
        ];
    }

    /**
     * @param  array<mixed>  $lines  The lines by key (see LINES); anything else in it is ignored
     */
    private static function make(mixed $portion, mixed $grams, array $lines, float $scale): ?self
    {
        $portion = self::text($portion, self::PORTION_MAX);
        $grams = self::grams($grams);
        $text = [];

        foreach (self::LINES as $key) {
            $text[$key] = self::text($lines[$key] ?? null, self::LINE_MAX);
        }

        if ($portion === null && $grams === null && array_filter($text) === []) {
            return null;
        }

        return new self(
            $portion, $grams,
            $text['kcal'], $text['protein'], $text['carbs'], $text['fat'],
            $text['sugar'], $text['addedSugar'], $text['fibre'], $text['sodium'],
            $scale,
        );
    }

    /**
     * Whole grams, at most 10,000; nothing usable or not above 0 is null.
     */
    private static function grams(mixed $value): ?int
    {
        $grams = NumberReader::read($value);

        return $grams === null || $grams < 0.5 ? null : (int) round(min(10000.0, $grams));
    }

    /**
     * Control characters become spaces, then whitespace is collapsed and the text cut.
     */
    private static function text(mixed $value, int $max): ?string
    {
        return NumberReader::text(is_string($value) ? preg_replace('/\p{Cc}/u', ' ', $value) : $value, $max);
    }
}
