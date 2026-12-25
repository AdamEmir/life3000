# Profile and daily targets

Body stats, goal and daily calorie/macro targets. Module: `app/Modules/Profile`; page: Settings > Body & targets
(`settings/body`, route `profile.body.edit`).

## What it does

One profile per user: height (cm), sex, birth date, activity level, goal (lose / maintain / gain), optional goal
weight, and four targets: kcal, protein, carbs, fat (g). The Today page shows the targets; until a profile is saved
it shows a "Set up your targets" card that links here.

## Target formula

Mifflin-St Jeor (`TargetCalculator`):

- BMR = 10 x weight(kg) + 6.25 x height(cm) - 5 x age + 5 (male) or - 161 (female).
- Calories = BMR x activity multiplier + goal adjustment, then floored at 1500 (male) / 1200 (female), rounded to 10.
  Multipliers: sedentary 1.2, light 1.375, moderate 1.55, active 1.725, very active 1.9. Goal adjustment: lose -500,
  maintain 0, gain +300.
- Protein = 1.8 g per kg body weight; fat = 25% of calories / 9; carbs = the remaining calories / 4 (never negative).

## Rules

- Leave any target empty and all four are recalculated from the stats; type all four to keep your own numbers.
- "Daily water (ml)" is an optional override of the water goal: 500 to 6,000 in steps of 250; blank means 35 ml per kg
  of the latest weight (see [Water](water.md)).
- Calculation needs a weight: a typed current weight (which is also logged as today's weight entry, replacing that
  day's entry) or the latest logged weight. With neither: 422 on `current_weight_kg`.
- Age uses the user's today (`users.timezone`), not UTC.
- The profile is only ever read through `$user->profile`; there is no way to address another user's profile.
