<?php

namespace App\Modules\Llm\Tasks;

/**
 * The JSON shape and rules every meal task shares, so the prompts cannot drift apart.
 */
final class MealPrompt
{
    public const SHAPE = '{"foods":[{"name":string,"quantity":number,"unit":string|null,"grams":integer,"kcal":integer,"protein_g":number,"carbs_g":number,"fat_g":number,"sugar_g":number|null,"added_sugar_g":number|null,"fibre_g":number|null,"sodium_mg":integer|null,"confidence":number,"portion":string,"reasoning":{"kcal":string,"protein":string,"carbs":string,"fat":string,"sugar":string,"added_sugar":string,"fibre":string,"sodium":string}}]}';

    public const RULES = 'Know Malaysian food and drinks well: Malay, Chinese, Indian and mamak dishes, kuih, hawker and '
        .'kopitiam food, local drinks such as teh tarik, kopi O, Milo ais, sirap bandung and air tebu, and the menus of '
        .'chains in Malaysia such as McDonald\'s, KFC, Marrybrown, Domino\'s, Tealive and ZUS Coffee. '
        .'Use Malaysian recipes and portions: a mamak or kopitiam drink is sweetened with sugar or condensed milk '
        .'unless the user says kurang manis or kosong. '
        .'name is the proper name of the food as a menu would write it, spelled correctly and capitalised, in the '
        .'language the user wrote it in ("Nasi Lemak Ayam Goreng", "Teh Tarik Kurang Manis"), with the brand '
        .'for a chain\'s item, for example "McDonald\'s Prosperity Burger (beef)" for "prosperuty beef burger mcd". '
        .'Split a set or combo meal into its parts, such as the burger, the fries and the drink, as separate foods. '
        .'kcal, protein_g, carbs_g, fat_g, sugar_g, added_sugar_g, fibre_g and sodium_mg are totals for the quantity eaten. '
        .'sugar_g is total sugar; added_sugar_g is sugar added in cooking or drinks, not the sugar foods have naturally. '
        .'Use null for sugar_g, added_sugar_g, fibre_g or sodium_mg only when you cannot tell. confidence is between 0 and 1. '
        .'grams is your estimate of the weight eaten in grams. portion is the amount you assumed, for example "1 plate, about 450 g". '
        .'Each reasoning line is one short plain sentence, under 25 words, that explains that number from the food itself '
        .'with the rough figures behind it, for example "Bun about 150 kcal, beef patty 250, cheese 60, sauce 40". '
        .'A reasoning line never mentions an earlier estimate, a correction, or what was kept, removed or changed. '
        .'With more than 10 foods, set portion and reasoning to null. '
        .'If there is no food, answer {"foods":[]}.';
}
