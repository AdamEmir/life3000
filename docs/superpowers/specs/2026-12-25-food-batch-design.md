# Food batch: water, logging streak and week strip, nutrient totals and trends

Date: 2026-12-25. Size: medium (three features, one batch). Third batch of the feature roadmap Adam picked on
2026-12-25 (after quick wins and the reminders upgrade; before body). Draft: `.superpowers/sdd/designs/food-batch-draft.md`.
Builds on `feat/quick-wins` (Today already shows the goal-estimate line in the weight card, `GoalEstimateLine.vue`, and
the `Account` module exports data).

## Adam's decisions (binding, verbatim from `decisions.md`)

- Streak: a day counts with at least one meal.
- Past days count any time (backfilling repairs the streak).
- Water goal default: 35 ml/kg, clamped 1.5–4 L, rounded to whole 250 ml glasses; user override.
- Trends on their own "Trends" page opened from the Food header.

## Why

Logging food is the app's daily habit. Three gaps make the habit weaker than it could be: water, the most common
"did I do it today?" question, has no place at all; nothing rewards logging day after day or shows at a glance which
days of the week are done; and the sugar, added sugar, fibre and sodium the app already stores per food
(`meal_items`, since the more-nutrients change) are never added up, so a user cannot see a salty week or a low-fibre
month. Malaysians eat a lot of salt and sugar (nasi lemak, teh tarik), so the sodium and added-sugar totals are the most
useful numbers we are not showing.

## Goals

### Water

- One tap logs a glass (250 ml) for the day; one tap removes one. A slim row shows progress against a daily goal:
  `Water ▓▓▓▓▓░░░░░░ 5 / 11 glasses · 1.25 / 2.75 L [−] [+ Glass]`.
- The row sits at the bottom of the Food today card on Today (today) and under the summary on the Food page (the shown
  day, so a past day can be filled in).
- **Goal:** latest weight kg × 35 ml, clamped to 1,500–4,000 ml, then rounded to whole 250 ml glasses (half a glass
  rounds up). Example: 80 kg → 2,800 → **2,750 ml = 11 glasses**. No weight logged → 2,000 ml (8 glasses) and the line
  "Log your weight to personalise this goal." The goal is computed when read, so it follows the latest weight.
- **Override:** "Daily water (ml)" on Settings → Body & targets, 500–6,000 in steps of 250, blank = automatic. Like the
  other targets it needs a saved body profile.
- **Basis of the formula:** the common adult guidance of 30–35 ml per kg; the top end because Malaysia is hot and
  humid. EFSA's adequate total water intake (2.0 L women, 2.5 L men, about 20 % of it from food) is the sanity check:
  the clamp keeps every result in a safe, ordinary range.
- **Undo, not confirm** (UI guide rule 8): `+ Glass` updates the row at once (optimistic) and, once stored, shows a
  toast "Added a glass" with **Undo**, which removes exactly that glass. `−` (shown once the count is above 0) removes
  the day's newest glass with no dialog. No SweetAlert2 confirm anywhere in water.
- The count is announced by one `role="status" aria-atomic="true"` sentence ("5 of 11 glasses"), never a bare number.
  Goal reached: the bar is full and the row says "Goal reached" with a check icon (not colour alone).
- At most 40 glasses (10 L) a day; the 41st tap is refused with "You can log up to 40 glasses a day."
- **Nudge** (Settings → Notifications, kind Nudge, type `water`): off by default, default time 15:00. Sent when the
  day's water is under half the goal. Title "Time for some water", body "You're behind on water today — have a glass."
  (no numbers on the lock screen). Opens Today. Disabled accounts get nothing (the dispatcher already skips them).

### Logging streak and week strip

- **What counts:** a day with at least one meal (`meals.eaten_on`). Water and weight do not count.
- **Streak:** consecutive logged days ending today. If today has no meal yet, counting starts from yesterday: today is
  still open and only breaks the streak once the user's local day ends. Back-filling a past day counts any time, so
  logging yesterday's dinner this morning repairs the streak. A deleted meal can break a streak after the fact; the
  strip always shows the truth.
- All of it is keyed by local dates (`$user->today()`, `eaten_on`), so the user's own time zone decides the day.
- **Today header:** a chip "12-day streak" with lucide `CalendarCheck` (not `Flame`, which is the kcal icon). A streak
  of 0 shows nothing (never "0-day streak"). The chip is text, not a control; its accessible text is "Logging streak:
  12 days in a row".
- **Week strip:** the Mon–Sun strip from the Food page (`DayNav.vue`) becomes its own component and is used on Today
  (this week) and on the Food page (the shown week). A logged day gets a small check under its number and ", logged" in
  its `aria-label` ("Monday, 21 December 2026, logged"). Today, when it is not the selected day, is marked by a
  `border-primary` outline instead of the old dot (the dot's place now holds the check). Tapping a day on Today opens
  that day on the Food page.

### Nutrient totals and trends

- **Totals.** Day and meal totals add up sugar, added sugar, fibre and sodium from the foods that have them, with a
  coverage count: "Based on 4 of 6 foods". A nutrient no food of the day has stays unknown ("Not known for this day's
  foods"), never 0. The remainder against targets stays kcal and macros only.
- **Food page:** under the macro bars a "More nutrients" disclosure (closed by default): total sugar (amount only),
  added sugar (eaten / limit), fibre (eaten / goal), sodium (eaten / limit), each with a bar, the numbers in text and a
  status in words ("Over the limit", "Under the limit", "Goal met", "Below the goal"). Not on Today.
- **My foods and history keep the four nutrients:** My foods gets the four optional fields (behind "More nutrients" in
  its form), "Save to My foods" from a meal row copies them, and history and usual meals carry them, so re-adding a
  past or saved food no longer drops its sugar and sodium. Servings scale them like kcal.
- **Trends page** (`/food/trends`, a "Trends" button in the Food header beside My foods). Ranges 7 days / 30 days
  (default) / 90 days. Two small line charts, one scale each: kcal with a dashed target line labelled in text, and
  protein with its dashed target. Days with no food are gaps, never zeros. Under 4 logged days in the range a stat line
  replaces each chart. Below the charts, range averages per logged day of added sugar, fibre and sodium against the
  limits, each with "known on 18 of 21 logged days", plus "Days over the sodium limit: 6 of 21". Each chart has a
  one-sentence `aria-label` summary and an `sr-only` table with `scope` headers. The target lines use today's targets,
  and the page says so ("Targets shown are your current targets.") because past targets are not stored.

### Recommended daily limits (defaults the user cannot be harmed by)

Fixed defaults in `config/nutrition.php`, not editable in this batch. Each is chosen so that following it cannot harm
a healthy adult: the sugar and sodium numbers are upper limits (eating less is never the risk), and the fibre number is
the lowest of the recommended amounts. The page shows them as guidance ("Based on WHO advice for adults"), not
medical advice; nothing in the app pushes anyone to eat more sugar or sodium to "reach" a number.

| Nutrient    | Shown as        | Default                                                                                          | Source                                                                                                                                                                                                                                                               |
| ----------- | --------------- | ------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Added sugar | limit (at most) | 10 % of the kcal target ÷ 4 kcal/g, rounded (2,000 kcal → 50 g; 2,520 → 63 g); no targets → 50 g | WHO, _Guideline: Sugars intake for adults and children_ (2015): free sugars under 10 % of energy, https://www.who.int/publications/i/item/9789241549028. Malaysian Dietary Guidelines 2020 (MOH/NCCFN) give the same under-10 % advice (cross-check before release). |
| Total sugar | amount only     | none (no official limit exists for total sugar)                                                  | —                                                                                                                                                                                                                                                                    |
| Fibre       | goal (at least) | 25 g                                                                                             | WHO, _Carbohydrate intake for adults and children: WHO guideline_ (2023): at least 25 g naturally occurring dietary fibre a day for adults, https://www.who.int/publications/i/item/9789240073593. Malaysia's RNI 2017 (MOH) as a cross-check before release.        |
| Sodium      | limit (at most) | 2,000 mg (= 5 g salt)                                                                            | WHO, _Guideline: Sodium intake for adults and children_ (2012): under 2 g sodium (5 g salt) a day, https://www.who.int/publications/i/item/9789241504836. MOH Malaysia's salt reduction advice uses the same 5 g salt (1 teaspoon).                                  |

## Today after the change (what moves)

```
Today                       [CalendarCheck 12-day streak]  [Log weight]*     (* desktop only, unchanged)
 Mon Tue Wed Thu Fri Sat Sun
 21  22  23  24  25  26  27                                 (25 = today, selected; 26–27 faded)
 ✓   ✓   ✓       ✓
┌ Food today ─────────────────────────────────┐
│ ring 1,085 / 2,520 kcal · 3 macro bars      │   unchanged
│ Breakfast · Roti canai · 360 kcal           │
│ Lunch · Nasi kandar · 725 kcal              │
│ + 1 more                                    │   ← meal lines capped at 2 (was: every meal)
│ Water ▓▓▓▓░░░ 5 / 11 glasses  [−] [+ Glass] │   ← new row
│ [Food]                                      │   unchanged
└─────────────────────────────────────────────┘
Latest weight (with the goal-estimate line) · Next car service · Insight      unchanged
                [ Log food ]   (thumb zone, unchanged)
```

- **Added:** the streak chip in the header, the week strip under the header, the water row in the Food today card.
- **Moved/shrunk:** the meal list shows at most two lines plus "+ N more" (the full list is one tap away on Food).
- **Unchanged:** the goal-estimate line stays in the Latest weight card; no sugar, fibre, sodium or trend chart on
  Today; the thumb-zone action stays "Log food".

## Non-goals

- No other glass sizes, no drink types (coffee, teh tarik), no caffeine or sugary-drink tracking; one glass = 250 ml.
- No editable nutrient limits, no limits for children, pregnancy or medical diets.
- No history of past targets (trend target lines use the current targets).
- The weekly AI insight and chat prompts do not get the new nutrients or water in this batch (no prompt change, no
  `llm:smoke` needed).
- No streak freeze, badges, confetti or push for a broken streak.
- Water and the streak do not feed the weekly insight's "3 logged days" rule.

## Anti-goals

- Never shame: a broken streak simply shows a smaller number (or none); no red, no "You lost your streak".
- Never colour alone for over/under limits or goal reached.
- Never a confirm dialog for a water tap or its removal.
- Never treat an unknown nutrient as 0 g, and never draw a day without food as a 0 kcal point.
- Never another user's water, meals or streak; every query goes through the signed-in user's relations.

## Approaches

- **Water storage** — (A) one row per tap with a client key, (B) one row per day with a ml counter, (C) a generic
  daily key/value table. **Chosen: A.** Undo removes exactly one row, a retried request is a no-op (unique per user and
  client key), and other glass sizes or a smarter nudge stay possible later. Rows are tiny (about 10 a day).
- **Water module** — own `app/Modules/Water` (model, routes, goal, nudge) vs. inside Nutrition. **Chosen: own module**;
  Nutrition is already the largest, and Today and Food only read water.
- **Streak** — (A) computed on read from distinct `eaten_on`, (B) a cached counter on users, (C) a daily summary
  table. **Chosen: A**; always right after edits, deletes and back-fills, one indexed query at personal scale.
- **Unknown nutrients** — (A) sum the known values with a coverage count, (B) unknown as 0, (C) null when any food is
  unknown. **Chosen: A**; B understates sugar and sodium, C makes almost every manual day "unknown".
- **Trends location** — decided by Adam: own page from the Food header.

## Edge cases

- **Double tap or network retry** on `+ Glass`: each tap has its own client key, so a retry of the same request adds
  nothing and two deliberate taps add two glasses. Optimistic water visits stay async (Inertia 3's default for
  optimistic visits) so a quick second tap does not cancel the first.
- **Undo after the glass is already gone** (pressed twice, or `−` used first): nothing happens and no error is shown.
- **Past days:** water and meals can be added to any day from 2000-01-01 to today through the Food page; future dates
  are refused (same rule as `FoodDayController::dayFrom`). A back-filled meal updates the strip and the streak.
- **Time zone change:** everything is keyed by local date, so travel only shifts which date is today; a streak can look
  one day longer or shorter on the day of travel. Accepted and documented. A meal dated after the user's today (possible
  only after moving west) is ignored by the streak.
- **Midnight on an open app:** Today and Food already reload on resume (`useReloadOnResume`), so the strip, streak and
  water roll over.
- **No targets:** the water goal still works (weight or 2 L); the streak works; trend charts show no target line and
  "Set up targets to compare."; the added-sugar limit falls back to 50 g.
- **Weight changes:** the automatic water goal follows the latest weight; past days are shown against today's goal.

## Constraints

Existing stack and rules: Laravel module in `app/Modules/`, Pest v4 tests (time-dependent ones freeze time), WCAG 2.2
AA and `.superpowers/sdd/designs/ui-guide.md` for every UI change, English first with Malay strings added for parity
(the parity test needs both), PHPDoc, DTOs, user scoping, the data export (`Account` module) keeps covering everything
the user logs, README, CHANGELOG and `docs/features/` updated.

## Left to the builder

Exact spacing of the water row and chip; chart heights; the wording of Malay strings (reviewed in the last task); the
order of rows inside "More nutrients" beyond sugar, added sugar, fibre, sodium.
