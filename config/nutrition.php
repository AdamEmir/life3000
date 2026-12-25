<?php

return [

    /*
    | Daily nutrient limits shown under "More nutrients" on the Food page. Adults, WHO advice.
    */
    'limits' => [
        // WHO "Guideline: sugars intake for adults and children" (2015): free sugars under 10 % of energy intake.
        'added_sugar_energy_share' => 0.10,
        // Used without kcal targets: 10 % of a 2,000 kcal reference diet, 4 kcal per gram.
        'added_sugar_fallback_g' => 50,
        // Common adult fibre guidance (WHO/FAO: at least 25 g a day).
        'fibre_min_g' => 25,
        // WHO "Guideline: sodium intake for adults and children" (2012): under 2 g sodium a day.
        'sodium_max_mg' => 2000,
    ],

];
