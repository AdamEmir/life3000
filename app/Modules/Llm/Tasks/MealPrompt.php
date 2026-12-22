<?php

namespace App\Modules\Llm\Tasks;

/**
 * The JSON shape and rules every meal task shares, so the prompts cannot drift apart.
 */
final class MealPrompt
{
    public const SHAPE = '{"foods":[{"name":string,"quantity":number,"unit":string|null,"kcal":integer,"protein_g":number,"carbs_g":number,"fat_g":number,"confidence":number,"portion":string,"reasoning":{"kcal":string,"protein":string,"carbs":string,"fat":string}}]}';

    public const RULES = 'kcal, protein_g, carbs_g and fat_g are totals for the quantity eaten. confidence is between 0 and 1. '
        .'portion is the amount you assumed, for example "1 plate, about 450 g". '
        .'Each reasoning line is one short plain sentence, under 20 words, on how that number was reached. '
        .'With more than 10 foods, set portion and reasoning to null. '
        .'If there is no food, answer {"foods":[]}.';
}
