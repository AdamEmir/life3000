<?php

namespace App\Modules\Llm\Tasks;

/**
 * The JSON shape and rules every meal task shares, so the prompts cannot drift apart.
 */
final class MealPrompt
{
    public const SHAPE = '{"foods":[{"name":string,"quantity":number,"unit":string|null,"grams":integer,"kcal":integer,"protein_g":number,"carbs_g":number,"fat_g":number,"sugar_g":number|null,"added_sugar_g":number|null,"fibre_g":number|null,"sodium_mg":integer|null,"confidence":number,"portion":string,"reasoning":{"kcal":string,"protein":string,"carbs":string,"fat":string,"sugar":string,"added_sugar":string,"fibre":string,"sodium":string}}]}';

    public const RULES = 'kcal, protein_g, carbs_g, fat_g, sugar_g, added_sugar_g, fibre_g and sodium_mg are totals for the quantity eaten. '
        .'sugar_g is total sugar; added_sugar_g is sugar added in cooking or drinks, not the sugar foods have naturally. '
        .'Use null for sugar_g, added_sugar_g, fibre_g or sodium_mg only when you cannot tell. confidence is between 0 and 1. '
        .'grams is your estimate of the weight eaten in grams. portion is the amount you assumed, for example "1 plate, about 450 g". '
        .'Each reasoning line is one short plain sentence, under 20 words, on how that number was reached. '
        .'With more than 10 foods, set portion and reasoning to null. '
        .'If there is no food, answer {"foods":[]}.';
}
