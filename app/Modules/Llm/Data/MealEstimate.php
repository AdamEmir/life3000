<?php

namespace App\Modules\Llm\Data;

/**
 * The foods the model estimated for a meal, at most 30.
 */
final readonly class MealEstimate
{
    /**
     * @param  list<FoodEstimate>  $foods
     */
    public function __construct(public array $foods) {}

    /**
     * Read and clamp the model's JSON answer; anything but a list of foods gives no foods.
     *
     * @param  array<string, mixed>  $json
     */
    public static function fromModelJson(array $json): self
    {
        $entries = $json['foods'] ?? null;
        $foods = [];

        if (is_array($entries)) {
            foreach ($entries as $entry) {
                $food = is_array($entry) ? FoodEstimate::fromModelEntry($entry) : null;

                if ($food !== null) {
                    $foods[] = $food;
                }

                if (count($foods) === 30) {
                    break;
                }
            }
        }

        return new self($foods);
    }

    /**
     * The estimate as a plain array.
     *
     * @return array{foods: list<array{name: string, quantity: float, unit: ?string, kcal: int, proteinG: float, carbsG: float, fatG: float, sugarG: ?float, addedSugarG: ?float, fibreG: ?float, sodiumMg: ?int, confidence: ?float, reasoning: ?array{portion: ?string, grams: ?int, kcal: ?string, protein: ?string, carbs: ?string, fat: ?string, sugar: ?string, addedSugar: ?string, fibre: ?string, sodium: ?string, scale: float}}>}
     */
    public function toArray(): array
    {
        return ['foods' => array_map(fn (FoodEstimate $food): array => $food->toArray(), $this->foods)];
    }
}
