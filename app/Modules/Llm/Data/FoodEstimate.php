<?php

namespace App\Modules\Llm\Data;

/**
 * One food the model estimated, already clamped to the meal ranges.
 */
final readonly class FoodEstimate
{
    /**
     * @param  string  $name  Food name, at most 120 characters
     * @param  float  $quantity  0.01–10,000
     * @param  string|null  $unit  At most 20 characters
     * @param  int  $kcal  Total for the quantity, 0–5,000
     * @param  float  $proteinG  0–1,000 g
     * @param  float  $carbsG  0–1,000 g
     * @param  float  $fatG  0–1,000 g
     * @param  float|null  $sugarG  Total sugar, 0–1,000 g; null when the model gave none
     * @param  float|null  $addedSugarG  Added sugar, 0–1,000 g; null when the model gave none
     * @param  float|null  $fibreG  Fibre, 0–1,000 g; null when the model gave none
     * @param  int|null  $sodiumMg  Sodium, 0–50,000 mg; null when the model gave none
     * @param  float|null  $confidence  0–1
     * @param  FoodReasoning|null  $reasoning  The portion assumed and why each number, when the model gave any
     */
    public function __construct(
        public string $name,
        public float $quantity,
        public ?string $unit,
        public int $kcal,
        public float $proteinG,
        public float $carbsG,
        public float $fatG,
        public ?float $sugarG,
        public ?float $addedSugarG,
        public ?float $fibreG,
        public ?int $sodiumMg,
        public ?float $confidence,
        public ?FoodReasoning $reasoning = null,
    ) {}

    /**
     * Read one model entry; null when it has no usable name.
     *
     * @param  array<mixed>  $entry
     */
    public static function fromModelEntry(array $entry): ?self
    {
        $name = NumberReader::text($entry['name'] ?? null, 120);

        if ($name === null) {
            return null;
        }

        $quantity = NumberReader::read($entry['quantity'] ?? null);
        $quantity = $quantity === null || $quantity <= 0 ? 1.0 : round(min(10000.0, max(0.01, $quantity)), 2);

        $confidence = NumberReader::read($entry['confidence'] ?? null);

        return new self(
            $name,
            $quantity,
            NumberReader::text($entry['unit'] ?? null, 20),
            (int) round(min(5000.0, max(0.0, NumberReader::read($entry['kcal'] ?? null) ?? 0.0))),
            self::grams($entry['protein_g'] ?? null),
            self::grams($entry['carbs_g'] ?? null),
            self::grams($entry['fat_g'] ?? null),
            self::knownGrams($entry['sugar_g'] ?? null),
            self::knownGrams($entry['added_sugar_g'] ?? null),
            self::knownGrams($entry['fibre_g'] ?? null),
            self::sodium($entry['sodium_mg'] ?? null),
            $confidence === null ? null : round(min(1.0, max(0.0, $confidence)), 2),
            FoodReasoning::fromModelEntry($entry),
        );
    }

    /**
     * Grams to 1 dp, clamped 0–1,000; unreadable is 0.
     */
    private static function grams(mixed $value): float
    {
        return round(min(1000.0, max(0.0, NumberReader::read($value) ?? 0.0)), 1);
    }

    /**
     * Grams to 1 dp, clamped 0–1,000; missing or unreadable is null (not known), unlike a macro.
     */
    private static function knownGrams(mixed $value): ?float
    {
        $grams = NumberReader::read($value);

        return $grams === null ? null : round(min(1000.0, max(0.0, $grams)), 1);
    }

    /**
     * Whole milligrams, clamped 0–50,000; missing or unreadable is null.
     */
    private static function sodium(mixed $value): ?int
    {
        $mg = NumberReader::read($value);

        return $mg === null ? null : (int) round(min(50000.0, max(0.0, $mg)));
    }

    /**
     * The food as a plain array.
     *
     * @return array{name: string, quantity: float, unit: ?string, kcal: int, proteinG: float, carbsG: float, fatG: float, sugarG: ?float, addedSugarG: ?float, fibreG: ?float, sodiumMg: ?int, confidence: ?float, reasoning: ?array{portion: ?string, grams: ?int, kcal: ?string, protein: ?string, carbs: ?string, fat: ?string, sugar: ?string, addedSugar: ?string, fibre: ?string, sodium: ?string, scale: float}}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'kcal' => $this->kcal,
            'proteinG' => $this->proteinG,
            'carbsG' => $this->carbsG,
            'fatG' => $this->fatG,
            'sugarG' => $this->sugarG,
            'addedSugarG' => $this->addedSugarG,
            'fibreG' => $this->fibreG,
            'sodiumMg' => $this->sodiumMg,
            'confidence' => $this->confidence,
            'reasoning' => $this->reasoning?->toArray(),
        ];
    }
}
