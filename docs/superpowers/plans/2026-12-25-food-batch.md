# Food batch Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add water tracking with a nudge, a logging streak and week strip on Today, and sugar/added sugar/fibre/sodium
totals with a Trends page.

**Architecture:** Nutrient totals extend the existing `NutritionTotals` DTO (new fields default to unknown) and the
grouped `FoodDiary::dailyTotals` query; limits come from `config/nutrition.php` through a `NutrientLimits` service. Water
is a new `app/Modules/Water` module (one row per tap with a client key, goal computed on read, a `ReminderSource`
nudge); Today and Food only read it. The streak is computed on read from distinct `meals.eaten_on`; the week strip is
extracted from `DayNav.vue` into `WeekStrip.vue`. Trends is a new Nutrition page with a `FoodTrendRange` enum and a
chart component built like `WeightChart.vue`.

**Tech Stack:** Laravel 13, PHP 8.5, Inertia 3 + Vue 3.5 TS, Tailwind 4, shadcn-vue, Chart.js/vue-chartjs, vue-sonner,
PostgreSQL, Pest v4, vite-plus tests (`tests/js`).

**Spec:** `docs/superpowers/specs/2026-12-25-food-batch-design.md` (UI rules: `.superpowers/sdd/designs/ui-guide.md`). Branch
`feat/food-batch` from `develop` (quick wins and the reminders upgrade are merged).

## Global Constraints

- English first: every new UI string goes into `lang/en.json` and, in the same task, `lang/ms.json` (the parity test
  `tests/Unit/TranslationParityTest.php` needs both); Task 7 reviews the Malay wording of every new key.
- WCAG 2.2 AA and the UI guide on every UI task: 44 px targets (`h-11` / `min-h-11 min-w-11`), visible focus, status
  never by colour alone, icons from `@lucide/vue` (`aria-hidden` beside text, a name when icon-only), no page-level
  horizontal scroll at 360 px, CSS tokens only (no raw hex), counts announced by one `role="status" aria-atomic="true"`
  sentence, Undo toast instead of a confirm for water, charts with an `aria-label` summary and an `sr-only` table.
- PHPDoc on every public method, model and DTO; DTOs are `final readonly` classes in the module's `Data/`; props are
  camelCase, posted fields snake_case.
- Modules in `app/Modules/<Name>/` with their own `routes.php` (auto-loaded) in `web`, `auth`, `verified`.
- Every query goes through the signed-in user's relations (`$user->meals()`, `$user->waterLogs()`, …); another user's
  row is never read, changed or counted.
- Time: "today" is `$user->today()` (user time zone; app time zone stays UTC). Days are `Y-m-d` dates. Streak, strip,
  water and trend day boundaries are the user's local dates. Every test that depends on now freezes time
  (`$this->travelTo(...)`).
- Disabled users (`users.disabled_at`) get no nudges (the dispatcher skips them; Task 4 pins it for water).
- One glass = 250 ml (`WaterLog::GLASS_ML`); at most 40 glasses a day (`WaterLog::MAX_PER_DAY`).
- Limits (`config/nutrition.php`): added sugar 10 % of the kcal target ÷ 4, rounded (no targets → 50 g); fibre at
  least 25 g; sodium at most 2,000 mg; total sugar amount only.
- An unknown nutrient is `null`, never 0; a day without food is a gap (`null`), never 0 kcal.
- Commit format `<type>: <short description>`; no AI attribution or `Co-Authored-By` lines.
- Checks before each commit: the task's tests, the full suite, `vendor/bin/phpstan`, `vendor/bin/pint`,
  `npx vp check --fix resources`, `npm run test:js`, `npm run types:check`; after route changes
  `php artisan wayfinder:generate --with-form`.

## Review Focus

1. A network retry or double-tap of `+ Glass` must not double-count, while two deliberate taps add two glasses → Task 3
   test `it ignores a retried glass`.
2. A day where only some foods have sodium shows the known sum with its coverage, and a day where none do shows
   unknown, not 0 mg → Task 1 tests `it sums known extra nutrients and counts coverage` and `it keeps extras null when
   nothing is known`.
3. A Kuala Lumpur user at 01:30 local (17:30 UTC the day before) gets their own today for water, streak and trends →
   Task 3 `it adds to the user's today`, Task 5 `it uses the user's time zone`, Task 6 `it uses the user's today`.
4. Re-adding a saved or past food keeps its sugar and sodium (scaled by servings), instead of silently dropping them →
   Task 2 JS tests `foodFromSaved scales the extra nutrients` and `foodFromPast copies the extra nutrients`.
5. Undo pressed after the glass is already gone (or with another user's key) does nothing and touches no other row →
   Task 3 tests `it does nothing when there is no glass to remove` and `it never touches another user's glass`.

---

### Task 1: Nutrient totals, limits and "More nutrients"

**Files:**

- Modify: `app/Modules/Nutrition/Data/NutritionTotals.php`: add promoted params after `fatG`, all with defaults so
  existing four-argument calls stay valid: `?float $sugarG = null`, `?float $addedSugarG = null`, `?float $fibreG = null`,
  `?int $sodiumMg = null`, `int $foodCount = 0`, `int $extrasKnown = 0` (foods with at least one of the four known).
  `fromItem()` fills them (`foodCount` 1; `extrasKnown` 1 when any of the four is not null). `zero()` unchanged.
- Modify: `app/Modules/Nutrition/Services/DailyTotals.php`: `sum()` adds each extra over the parts that know it (grams in
  tenths, sodium as int), `null` when no part knows it, and adds the two counts. `progress()` leaves the four extras
  `null` and the counts 0 in `remaining`.
- Modify: `app/Modules/Nutrition/Services/FoodDiary.php` (`dailyTotals`): also `sum(meal_items.sugar_g)`,
  `sum(added_sugar_g)`, `sum(fibre_g)`, `sum(sodium_mg)` (SQL `sum` is null when all are null), `count(*) as
  food_count`, `count(*) filter (where sugar_g is not null or added_sugar_g is not null or fibre_g is not null or
  sodium_mg is not null) as extras_known`; grams rounded to 1 dp.
- Create: `config/nutrition.php`: `'limits' => ['added_sugar_energy_share' => 0.10, 'added_sugar_fallback_g' => 50,
  'fibre_min_g' => 25, 'sodium_max_mg' => 2000]`, each with a comment naming its source (spec table).
- Create: `app/Modules/Nutrition/Data/NutrientLimitsData.php`: `int $addedSugarMaxG`, `int $fibreMinG`,
  `int $sodiumMaxMg`.
- Create: `app/Modules/Nutrition/Services/NutrientLimits.php`: `for(?DailyTargets $targets): NutrientLimitsData`
  (`round(kcal × share / 4)` when targets exist, else the fallback).
- Modify: `app/Modules/Nutrition/Http/Controllers/FoodDayController.php` (`index`): prop `nutrientLimits`
  (PHPDoc props list updated).
- Create: `resources/js/components/nutrition/MoreNutrients.vue`: props `eaten: NutritionTotals`, `limits:
  NutrientLimits`. A `h-11` disclosure button "More nutrients" (`aria-expanded`, `aria-controls`, closed by default).
  Rows: Total sugar (amount only), Added sugar ("18.5 / 63 g", bar, "Over the limit" / "Under the limit"), Fibre
  ("12 / 25 g", "Goal met" / "Below the goal"), Sodium ("1,850 / 2,000 mg", "Over the limit" / "Under the limit"); a
  null value reads "Not known for this day's foods"; when `0 < extrasKnown < foodCount`: "Based on :known of :count
  foods". Footnote "Based on WHO advice for adults." Bars use `bg-progress` / `bg-destructive-text` tokens, never the
  only cue.
- Modify: `resources/js/pages/nutrition/Index.vue` (MoreNutrients under `NutritionSummary` in the summary card; prop
  `nutrientLimits`), `resources/js/types/nutrition.ts` (`NutritionTotals` extras and counts; `NutrientLimits` type).
- Modify: `tests/Pest.php` (`logMeal`): a food array may carry index 5, `array{sugar_g?: float, added_sugar_g?: float,
  fibre_g?: float, sodium_mg?: int}`, merged into the item.
- Test: `tests/Unit/Nutrition/DailyTotalsTest.php`, `tests/Feature/Nutrition/NutrientLimitsTest.php` (Create),
  `tests/Feature/Nutrition/FoodDayTest.php`, `tests/Feature/Nutrition/FoodDiaryRangeTest.php`

**Interfaces:**

- Produces: `NutritionTotals` fields `sugarG, addedSugarG, fibreG, sodiumMg, foodCount, extrasKnown`;
  `NutrientLimits::for(?DailyTargets): NutrientLimitsData`; `FoodDiary::dailyTotals()` values carry the extras; Food page
  prop `nutrientLimits`; TS types `NutritionTotals` (extended) and `NutrientLimits`; `logMeal` extras.

- [ ] **Step 1: Write the failing tests:**
    - `DailyTotalsTest` `it sums known extra nutrients and counts coverage`: parts `(100 kcal, sugarG 5.0, fibreG 2.5,
      sodiumMg 400, foodCount 1, extrasKnown 1)`, `(200 kcal, sugarG 3.2, foodCount 1, extrasKnown 1)`, `(50 kcal, all
      extras null, foodCount 1, extrasKnown 0)` → `sugarG 8.2`, `addedSugarG null`, `fibreG 2.5`, `sodiumMg 400`,
      `foodCount 3`, `extrasKnown 2`, `kcal 350`.
    - `DailyTotalsTest` `it keeps extras null when nothing is known`: two parts without extras → all four `null`,
      `extrasKnown 0`, `foodCount 2`.
    - `DailyTotalsTest` `it leaves extras out of the remainder`: `progress()` with targets → `remaining->sodiumMg` null,
      `remaining->foodCount` 0, `remaining->kcal` unchanged from today's behaviour.
    - `NutrientLimitsTest` `it scales added sugar with the kcal target`: targets 2,520 kcal → `addedSugarMaxG 63`,
      `fibreMinG 25`, `sodiumMaxMg 2000`; 2,000 kcal → 50.
    - `NutrientLimitsTest` `it falls back to 50 g without targets`: `for(null)` → `addedSugarMaxG 50`.
    - `FoodDayTest` `it sends the extra nutrients and limits`: time frozen `2026-12-25 12:00` UTC; profile target 2,520
      kcal; meal today with foods `['Nasi lemak', 650, …, ['sodium_mg' => 900, 'added_sugar_g' => 4.0]]` and
      `['Teh tarik', 120, …, ['added_sugar_g' => 18.5]]` and `['Pisang', 90]` → props `day.eaten.sodiumMg 900`,
      `day.eaten.addedSugarG 22.5`, `day.eaten.fibreG null`, `day.eaten.foodCount 3`, `day.eaten.extrasKnown 2`,
      `nutrientLimits.addedSugarMaxG 63`.
    - `FoodDiaryRangeTest` `it adds the extra nutrients per day`: two foods on `2026-12-20` with sodium 400 and 250 and
      one without → that day's `sodiumMg 650`, `foodCount 3`, `extrasKnown 2`; a day with no extras → `sodiumMg null`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Unit/Nutrition/DailyTotalsTest.php
      tests/Feature/Nutrition/NutrientLimitsTest.php tests/Feature/Nutrition/FoodDayTest.php
      tests/Feature/Nutrition/FoodDiaryRangeTest.php`. Expected: FAIL (unknown named parameter / missing prop).
- [ ] **Step 3: Implement** the DTO, sums, SQL, config, limits service, prop and `MoreNutrients.vue`, with en + ms
      strings.
- [ ] **Step 4: Run** the files, the full suite and the checks. Expected: PASS (existing Insights tests still pass:
      `SummaryFoodDay` reads only kcal and macros).
- [ ] **Step 5: Commit** `feat: sugar, fibre and sodium totals with daily limits on the Food page`

### Task 2: My foods and history keep the four nutrients

**Files:**

- Create: `database/migrations/2026_12_30_000001_add_more_nutrients_to_saved_foods_table.php`: nullable `sugar_g`,
  `added_sugar_g`, `fibre_g` and `sodium_mg` with the same types as
  `2026_12_28_000001_add_more_nutrients_to_meal_items_table.php`; `down()` drops them.
- Modify: `app/Modules/Nutrition/Models/SavedFood.php` (fillable, casts, `@property`), `Data/SavedFoodData.php`
  (`?float sugarG, ?float addedSugarG, ?float fibreG, ?int sodiumMg`, per serving), `Http/Requests/SaveSavedFoodRequest.php`
  (same rules as `SaveMealRequest` foods: grams `nullable|numeric|between:0,1000`, sodium `nullable|integer|between:0,50000`;
  decimal comma and "1,200" sodium read as in that request; blank → `null`, not 0).
- Modify: `app/Modules/Nutrition/Data/PastFoodData.php` (same four fields) and `Services/FoodHistory.php` (`foods()` SQL
  selects `mi.sugar_g, mi.added_sugar_g, mi.fibre_g, mi.sodium_mg`; `usualMeals()` already goes through `fromItem`).
- Modify: `resources/js/lib/nutrition.ts`: `foodFromSaved()` scales the four by servings (grams 1 dp via `knownGrams`,
  sodium `Math.round`, null → `''`); `foodFromPast()` copies them. `resources/js/types/nutrition.ts`: `SavedFood` and
  `PastFood` get `sugarG, addedSugarG, fibreG: number | null`, `sodiumMg: number | null`.
- Modify: `resources/js/components/nutrition/SavedFoodsSheet.vue`: the four optional fields (labels "Total sugar (g)",
  "Added sugar (g)", "Fibre (g)", "Sodium (mg)" as in `FoodRow.vue`) behind a "More nutrients" toggle in both the add
  and edit forms; errors under each field with `aria-describedby`.
- Modify: `resources/js/components/nutrition/FoodRow.vue` (`saveToMyFoods`): post the row's four values and map their
  errors.
- Modify: `app/Modules/Account/Services/DataExport.php` (`myFoods`): columns `sugar_g, added_sugar_g, fibre_g,
  sodium_mg` after `fat_g`.
- Test: `tests/Feature/Nutrition/SavedFoodTest.php`, `tests/Feature/Nutrition/FoodHistoryTest.php`,
  `tests/js/lib/nutrition.test.ts`, `tests/Feature/Account/DataExportTest.php`

**Interfaces:**

- Consumes: `logMeal` extras (Task 1).
- Produces: saved-food fields `sugar_g, added_sugar_g, fibre_g, sodium_mg`; `SavedFoodData`/`PastFoodData` extras; TS
  `SavedFood`/`PastFood` extras.

- [ ] **Step 1: Write the failing tests:**
    - `SavedFoodTest` `it saves the extra nutrients`: POST `food.saved.store` with `sugar_g '4,5'`, `added_sugar_g ''`,
      `fibre_g '1.5'`, `sodium_mg '1,200'` → row `sugar_g "4.5"`, `added_sugar_g null`, `fibre_g "1.5"`, `sodium_mg 1200`;
      the Food page prop `savedFoods.0.sodiumMg` is 1200 and `addedSugarG` null.
    - `SavedFoodTest` `it refuses out-of-range extras`: `sodium_mg 50001` and `fibre_g -1` → 422 on both fields.
    - `FoodHistoryTest` `it carries the extra nutrients`: a past food with sugar 12 and sodium 640 → `foods()[0]->food`
      has `sugarG 12.0`, `sodiumMg 640`, `fibreG null`; `usualMeals()` breakfast group's food has the same.
    - `nutrition.test.ts` `foodFromSaved scales the extra nutrients`: saved `{kcal 200, sugarG 4.2, addedSugarG null,
      fibreG 1.5, sodiumMg 333}`, servings 1.5 → `sugar_g '6.3'`, `added_sugar_g ''`, `fibre_g '2.3'`, `sodium_mg '500'`.
    - `nutrition.test.ts` `foodFromPast copies the extra nutrients`: `{sugarG 12, addedSugarG 8.5, fibreG null,
      sodiumMg 640}` → `'12'`, `'8.5'`, `''`, `'640'`.
    - `DataExportTest` `it exports the extra nutrients of my foods`: `my-foods.csv` header contains
      `sugar_g,added_sugar_g,fibre_g,sodium_mg` and the row has `1200`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Nutrition/SavedFoodTest.php
      tests/Feature/Nutrition/FoodHistoryTest.php tests/Feature/Account/DataExportTest.php` and
      `npx vp test tests/js/lib/nutrition.test.ts`. Expected: FAIL.
- [ ] **Step 3: Implement** the migration, model, DTOs, request, SQL, JS helpers, sheet fields, row save and export
      columns, with en + ms strings.
- [ ] **Step 4: Run** the files, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: my foods and food history keep sugar, fibre and sodium`

### Task 3: Water

**Files:**

- Create: `database/migrations/2026_12_30_000002_create_water_logs_table.php`: `id`, `user_id` (foreign, cascade on
  delete), `drunk_on` date, `ml` unsigned small int, `client_key` uuid, timestamps; unique `(user_id, client_key)`,
  index `(user_id, drunk_on)`.
- Create: `database/migrations/2026_12_30_000003_add_water_goal_ml_to_profiles_table.php`: nullable unsigned small int
  `water_goal_ml`.
- Create: `app/Modules/Water/Models/WaterLog.php` (`GLASS_ML = 250`, `MAX_PER_DAY = 40`; casts `drunk_on`
  `immutable_date:Y-m-d`), `database/factories/WaterLogFactory.php`.
- Modify: `app/Models/User.php`: `waterLogs(): HasMany<WaterLog, $this>`.
- Create: `app/Modules/Water/Enums/WaterGoalSource.php`: `Weight = 'weight'`, `Custom = 'custom'`, `Default = 'default'`.
- Create: `app/Modules/Water/Data/WaterGoalData.php` (`int $ml`, `int $glasses`, `WaterGoalSource $source`) and
  `Data/WaterDay.php` (`string $date`, `int $glasses`, `int $ml`, `WaterGoalData $goal`).
- Create: `app/Modules/Water/Services/WaterGoal.php`: `for(User $user): WaterGoalData`. Custom when
  `profile.water_goal_ml` is set; else with a latest weight `glasses = round(clamp(kg × 35, 1500, 4000) / 250)` (PHP
  `round`, half up), `ml = glasses × 250`; else 2,000 ml / 8 glasses, `Default`.
- Create: `app/Modules/Water/Services/WaterDiary.php`: `forDay(User $user, CarbonImmutable $day): WaterDay`.
- Create: `app/Modules/Water/Http/Requests/StoreWaterLogRequest.php` (`date` required `date_format:Y-m-d`,
  `after_or_equal:2000-01-01`, `before_or_equal:` the user's today; `client_key` required uuid) and
  `Http/Requests/WaterDayRequest.php` (`date`, same rules).
- Create: `app/Modules/Water/Http/Controllers/WaterLogController.php`:
    - `store(StoreWaterLogRequest): RedirectResponse`: `createOrFirst` on `client_key` with `ml = 250`; when the day
      already has 40 rows (and the key is new) → `ValidationException` on `date`: "You can log up to 40 glasses a day."
      No flash toast (the client shows the Undo toast).
    - `destroy(Request, string $clientKey): RedirectResponse`: deletes the user's row with that key, if any.
    - `destroyLast(WaterDayRequest): RedirectResponse`: deletes the user's newest row (highest id) on `date`, if any.
- Create: `app/Modules/Water/routes.php` (prefix `water`, name `water.`): `POST /` → `store` (`water.store`);
  `DELETE last` → `destroyLast` (`water.destroyLast`, `?date=`); `DELETE {clientKey}` → `destroy` (`water.destroy`,
  `whereUuid`).
- Modify: `app/Http/Controllers/TodayController.php` and `app/Modules/Nutrition/Http/Controllers/FoodDayController.php`:
  prop `water` (`WaterDay` for today / the shown day; PHPDoc props lists).
- Modify: `app/Modules/Profile/Models/Profile.php`, `Http/Requests/UpdateBodyProfileRequest.php` (`water_goal_ml`
  `nullable|integer|between:500,6000|multiple_of:250`), `Data/ProfileData.php` (`?int $waterGoalMl`),
  `resources/js/pages/settings/Body.vue` (field "Daily water (ml)", helper "Leave blank to use 35 ml per kg of your
  latest weight.", `inputmode="numeric"`, `step=250`).
- Create: `resources/js/types/water.ts` (`WaterGoal`, `WaterDay`), `resources/js/lib/water.ts`
  (`waterAfter(water: WaterDay, delta: 1 | -1): WaterDay`, clamped 0–40, `ml = glasses × 250`).
- Create: `resources/js/components/water/WaterRow.vue`, props `water: WaterDay`:
    - Label "Water", a bar (`bg-progress`, `aria-hidden`), text "5 / 11 glasses · 1.25 / 2.75 L" (`formatGrams`-style
      locale numbers), one `role="status" aria-atomic="true"` sentence ":count of :goal glasses"; at or above the goal
      "Goal reached" with a `Check` icon; source `default` adds "Log your weight to personalise this goal."
    - `−` (icon `Minus`, `aria-label` "Remove a glass", `min-h-11 min-w-11`, only when `glasses > 0`) →
      `router.delete(destroyLast({ query: { date } }))`; `+ Glass` (`Plus` icon + text) → `router.post(store(), { date,
      client_key: newClientKey() })`. Both with `only: ['water']`, `preserveScroll: true`, `optimistic: (p) => ({ water:
      waterAfter(p.water, ±1) })` and left async (Inertia 3's default for optimistic visits) so quick taps don't cancel
      each other.
    - On a stored glass: `toast(trans('Added a glass'), { action: { label: trans('Undo'), onClick: () => router.delete(
      destroy(key), { only: ['water'], preserveScroll: true, optimistic: −1 }) } })`. A refused tap → `toast.error`
      with the server message; network error → "Could not save. Check your connection and try again."
    - No `useConfirm`; motion only on the bar width, `motion-safe:` classes.
- Modify: `resources/js/pages/Dashboard.vue` (WaterRow at the bottom of the Food today card's content, before the Food
  button) and `resources/js/pages/nutrition/Index.vue` (WaterRow in the summary card under `MoreNutrients`, separated
  by `border-t`; add `water` to the estimate poll's `only` list).
- Modify: `app/Modules/Account/Services/DataExport.php`: new `water.csv` (`drunk_on, ml, created_at` in the user's time
  zone) and `water_goal_ml` in `body-profile.csv`; `tests/Feature/Account/DataExportTest.php` `EXPORT_FILES` gains
  `water.csv`.
- Test: `tests/Feature/Water/WaterGoalTest.php`, `tests/Feature/Water/WaterLogTest.php`,
  `tests/Feature/Profile/BodyProfileTest.php`, `tests/Feature/Account/DataExportTest.php`, `tests/js/lib/water.test.ts`

**Interfaces:**

- Produces: `User::waterLogs()`; `WaterGoal::for(User): WaterGoalData`; `WaterDiary::forDay(User, CarbonImmutable):
  WaterDay`; `WaterLog::GLASS_ML`, `WaterLog::MAX_PER_DAY`; routes `water.store`, `water.destroy`, `water.destroyLast`;
  prop `water` on Today and Food; TS `WaterDay`, `waterAfter()`; component `WaterRow.vue`.

- [ ] **Step 1: Write the failing tests** (time frozen at `2026-12-25 12:00` UTC, user time zone UTC unless stated):
    - `WaterGoalTest` `it uses 35 ml per kg in whole glasses`: latest weight 80 → `ml 2750`, `glasses 11`, source
      `weight`; 63 → 2250 / 9.
    - `it rounds half a glass up`: 75 kg (2,625 ml = 10.5 glasses) → 2750 / 11.
    - `it clamps to 1.5–4 L`: 40 kg → 1500 / 6; 130 kg → 4000 / 16.
    - `it uses the latest weight`: entries 90 kg on Dec 1 and 80 kg on Dec 20 → 2750.
    - `it falls back to 2 litres without a weight`: no entries → 2000 / 8 / `default`.
    - `it prefers the user's own goal`: `water_goal_ml 3000` and 80 kg → 3000 / 12 / `custom`.
    - `WaterLogTest` `it adds a glass to today`: POST `water.store` `{date: '2026-12-25', client_key: <uuid>}` →
      redirect; one row, `ml 250`, `drunk_on 2026-12-25`; Today prop `water.glasses 1`, `water.ml 250`.
    - `it ignores a retried glass`: the same body posted twice → one row; two different keys → two rows.
    - `it adds a glass to a past day`: date `2026-12-20` → row on the 20th; Food page `?date=2026-12-20` prop
      `water.date '2026-12-20'`, `water.glasses 1`; Today `water.glasses 0`.
    - `it refuses a future day and a day before 2000`: `2026-12-26` and `1999-12-31` → 422 on `date`.
    - `it adds to the user's today`: user `Asia/Kuala_Lumpur`, now `2026-12-24 17:30` UTC → `2026-12-25` accepted;
      the same post for a UTC user → 422.
    - `it caps a day at 40 glasses`: 40 rows on the 25th → the 41st → 422 `date` "You can log up to 40 glasses a day.";
      a retry of an already stored key on that full day → redirect, still 40.
    - `it undoes one glass by its key`: three glasses → DELETE `water.destroy` with the second's key → the other two
      remain.
    - `it removes the day's newest glass`: two glasses on the 25th and one on the 24th → DELETE
      `water.destroyLast?date=2026-12-25` → the newer 25th row is gone, the older 25th and the 24th remain.
    - `it does nothing when there is no glass to remove`: both DELETEs with nothing to delete → redirect, no errors.
    - `it never touches another user's glass`: DELETE `water.destroy` with another user's key and `destroyLast` on a
      date only the other user has → the other user's rows remain.
    - `it is for signed-in users only`: guest POST → redirect to `login`.
    - `BodyProfileTest` `it saves a water goal`: `water_goal_ml 3000` saved; `3100` and `400` → 422; blank → `null`.
    - `DataExportTest` `it exports water`: two glasses → `water.csv` has two data rows with `250`; `body-profile.csv`
      header has `water_goal_ml`.
    - `water.test.ts` `waterAfter adds and removes a glass`: `{glasses 5, ml 1250}` +1 → `6 / 1500`; `{0}` −1 → `0 / 0`;
      `{40}` +1 → 40.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Water tests/Feature/Profile/BodyProfileTest.php
      tests/Feature/Account/DataExportTest.php` and `npx vp test tests/js/lib/water.test.ts`. Expected: FAIL.
- [ ] **Step 3: Implement** the module, migrations, profile field, props, `WaterRow.vue` and both placements, export,
      with en + ms strings; run `php artisan wayfinder:generate --with-form`.
- [ ] **Step 4: Run** the files, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: log water by the glass on Today and the Food page`

### Task 4: Water nudge

**Files:**

- Create: `app/Modules/Water/Reminders/WaterNudge.php` implementing `ReminderSource` (model:
  `app/Modules/Nutrition/Reminders/MealLogNudge.php`): type `water`, kind `Nudge`, label "Water reminder", description
  "An afternoon nudge to drink water, only when you're under half your daily goal.", `defaultEnabled()` false,
  `defaultTime()` `'15:00'`. `due()`: the local day's `WaterDiary` ml `<` goal ml ÷ 2 → one `Reminder('water', <local
  Y-m-d>, "Time for some water", "You're behind on water today — have a glass.", route('dashboard', absolute: false))`;
  else `[]`. `summary()` returns the first.
- Modify: `config/reminders.php`: `WaterNudge::class` after `MealLogNudge::class`.
- Test: `tests/Feature/Water/WaterNudgeTest.php`

**Interfaces:**

- Consumes: `WaterDiary::forDay()`, `WaterGoal` (Task 3).
- Produces: reminder type `water`.

- [ ] **Step 1: Write the failing tests** (time frozen at `2026-12-25 07:00` UTC = 15:00 in Kuala Lumpur; user
      `Asia/Kuala_Lumpur`, latest weight 80 kg → goal 2,750 ml):
    - `it nudges when under half the goal`: 5 glasses today → `toEqual([new Reminder('water', '2026-12-25', 'Time for
      some water', "You're behind on water today — have a glass.", '/dashboard')])`.
    - `it stays quiet at half the goal`: `water_goal_ml 3000`, 6 glasses (1,500 ml) → `[]`.
    - `it counts only the local day`: 10 glasses dated `2026-12-24` and none today → due.
    - `it uses the default goal without a weight`: no weight; 3 glasses → due; 4 glasses → `[]`.
    - `it is an opt-in afternoon nudge`: type `water`, kind `Nudge`, `defaultEnabled()` false, `defaultTime()` `15:00`;
      Settings → Notifications prop `reminders` contains type `water`.
    - `it nudges once at the chosen time`: `fakeVapid()`, `Notification::fake()`, `pushDevice()`, preference `water`
      enabled at `15:00`; `reminders:dispatch` at `06:45` UTC → nothing; at `07:00` → one `ReminderNotification` of type
      `water`; at `07:15` → still one.
    - `it sends no water nudge to a disabled account`: as above with `disabled_at` set → `Notification::assertNothingSent()`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Water/WaterNudgeTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the source and config line, with en + ms strings.
- [ ] **Step 4: Run** the file, the full suite (including `ReminderRegistryTest`) and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: optional afternoon water nudge`

### Task 5: Logging streak and week strip

**Files:**

- Create: `app/Modules/Nutrition/Services/LoggingStreak.php`:
    - `current(User $user): int`: distinct `eaten_on <= today` through `$user->meals()`, newest first (lazily read);
      start at today when logged, else yesterday; count consecutive dates; stop at the first gap.
    - `loggedDates(User $user, CarbonImmutable $from, CarbonImmutable $to): list<string>` (Y-m-d, ascending).
- Modify: `app/Http/Controllers/TodayController.php`: props `today` (Y-m-d), `streak` (int), `loggedDates` (this
  week, Monday via `startOfWeek(CarbonInterface::MONDAY)` to Sunday).
- Modify: `app/Modules/Nutrition/Http/Controllers/FoodDayController.php`: prop `loggedDates` for the shown day's week.
- Modify: `resources/js/lib/week.ts`: `weekStrip(date, today, loggedDates: readonly string[] = [])`; `StripDay` gains
  `logged: boolean`.
- Create: `resources/js/components/nutrition/WeekStrip.vue` (props `date`, `today`, `loggedDates`): the `<ol
  data-week-strip>` moved out of `DayNav.vue:132-186`; a logged day shows a `Check` icon (`aria-hidden`) under its number
  and `aria-label` ":date, logged"; today when not selected gets a `border border-primary` instead of the dot.
- Modify: `resources/js/components/nutrition/DayNav.vue` (renders `WeekStrip`; new prop `loggedDates`).
- Create: `resources/js/components/nutrition/StreakChip.vue` (prop `count`; renders nothing at 0; `CalendarCheck`
  `aria-hidden` + ":count-day streak"; `sr-only` "Logging streak: :count days in a row" with the visible text
  `aria-hidden`).
- Modify: `resources/js/pages/Dashboard.vue`: `StreakChip` in the header row beside the title; `WeekStrip` (`date` =
  `today`) under the header; meal lines capped at 2 plus "+ :count more" (`text-muted-foreground`); goal-estimate line
  and other cards unchanged.
- Modify: `resources/js/pages/nutrition/Index.vue` (pass `loggedDates`; add it to the estimate poll's `only` list).
- Test: `tests/Feature/Nutrition/LoggingStreakTest.php`, `tests/Feature/DashboardTest.php`,
  `tests/Feature/Nutrition/FoodDayTest.php`, `tests/js/lib/week.test.ts`

**Interfaces:**

- Consumes: `User::waterLogs()` (Task 3, only to prove water does not count).
- Produces: `LoggingStreak::current(User): int`, `LoggingStreak::loggedDates(User, CarbonImmutable, CarbonImmutable):
  list<string>`; props `today`, `streak`, `loggedDates` on Today and `loggedDates` on Food; `WeekStrip.vue`,
  `StreakChip.vue`.

- [ ] **Step 1: Write the failing tests** (time frozen at `2026-12-25 12:00` UTC, user UTC unless stated; "meal on X" =
      `logMeal($user, X, MealType::Lunch, [['Nasi', 500]])`):
    - `it counts consecutive days ending today`: meals on 22, 23, 24, 25 Dec → 4.
    - `it keeps today open`: meals on 22, 23, 24 → 3.
    - `it breaks on a missed day`: meals on 21, 22, 24 → 1; add 25 → 2.
    - `it is zero after two empty days`: meals on 20, 21 → 0.
    - `it is repaired by a back-filled day`: meals on 22, 24, 25 → 2; then a meal on 23 → 4.
    - `it counts a day once`: three meals on 25 and one on 24 → 2.
    - `it uses the user's time zone`: now `2026-12-24 17:30` UTC; meals on 24 and 25; a `Asia/Kuala_Lumpur` user → 2; a
      UTC user with the same meals → 1 (the 25th is after their today and is ignored).
    - `it ignores water and other users`: water on 25, another user's meals on 24 and 25 → 0.
    - `it lists the logged dates of a week`: meals on 21 and 23 → `loggedDates(user, 2026-12-21, 2026-12-27)` is
      `['2026-12-21', '2026-12-23']`.
    - `DashboardTest` `it shows the streak and this week`: meals on 21, 23, 24, 25 → props `streak 3`, `today
      '2026-12-25'`, `loggedDates ['2026-12-21', '2026-12-23', '2026-12-24', '2026-12-25']`.
    - `FoodDayTest` `it marks the logged days of the shown week`: `?date=2026-12-16` with meals on 15 and 23 →
      `loggedDates ['2026-12-15']`.
    - `week.test.ts` `marks logged days`: `weekStrip('2026-12-25', '2026-12-25', ['2026-12-21'])` → day 0 `logged true`,
      day 4 `logged false`; without the third argument every `logged` is false.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Nutrition/LoggingStreakTest.php
      tests/Feature/DashboardTest.php tests/Feature/Nutrition/FoodDayTest.php` and `npx vp test tests/js/lib/week.test.ts`.
      Expected: FAIL.
- [ ] **Step 3: Implement** the service, props, `week.ts` change, `WeekStrip.vue`, `StreakChip.vue`, `DayNav.vue` and
      Today layout, with en + ms strings.
- [ ] **Step 4: Run** the files, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: logging streak and week strip on Today`

### Task 6: Trends page

**Files:**

- Create: `app/Modules/Nutrition/Enums/FoodTrendRange.php`: `SevenDays = '7d'`, `ThirtyDays = '30d'`, `NinetyDays =
  '90d'`; `days(): int`; `since(CarbonImmutable $today): CarbonImmutable` (= today − (days − 1)).
- Create: `app/Modules/Nutrition/Data/TrendDay.php` (`string $date`, `?int $kcal`, `?float $proteinG`),
  `Data/TrendAverages.php` (`?int $kcal`, `?float $proteinG`, `?float $addedSugarG`, `int $addedSugarDays`, `?float
  $fibreG`, `int $fibreDays`, `?int $sodiumMg`, `int $sodiumDays`, `int $sodiumDaysOver`), `Data/FoodTrendsData.php`
  (`string $range`, `string $from`, `string $to`, `list<TrendDay> $days`, `int $loggedDays`, `?DailyTargets $targets`,
  `NutrientLimitsData $limits`, `TrendAverages $averages`).
- Create: `app/Modules/Nutrition/Services/FoodTrends.php`: `for(User $user, FoodTrendRange $range): FoodTrendsData`.
  One `FoodDiary::dailyTotals()` call; every date of the range in `days` (no food → `null`s); averages per logged day
  (kcal rounded to int, grams to 1 dp, sodium to int); each extra averaged over the logged days that know it, with that
  count; `sodiumDaysOver` counts days with sodium `>` the limit.
- Create: `app/Modules/Nutrition/Http/Controllers/FoodTrendsController.php`: `index(Request, FoodTrends):
  Response` renders `nutrition/Trends` with prop `trends`; unknown `range` → `30d`.
- Modify: `app/Modules/Nutrition/routes.php`: `Route::get('trends', [FoodTrendsController::class, 'index'])
  ->name('trends')` (→ `food.trends`).
- Create: `resources/js/components/nutrition/TrendChart.vue`, following `WeightChart.vue` (theme colours from CSS
  tokens, reveal respecting reduced motion, `Skeleton` while loading): props `points: { date: string; value: number |
  null }[]`, `target: number | null`, `unit: 'kcal' | 'g'`, `label: string`, `loading?: boolean`; `spanGaps: false`;
  area fill ≤ 20 %; target as a dashed line with a text label ("Target 2,520 kcal"); `aria-label` summary ("Calories
  over the last 30 days: average 1,850 kcal on 21 logged days; target 2,520 kcal.") and an `sr-only` table (`scope`
  headers; a day without food reads "Not logged").
- Create: `resources/js/components/nutrition/NutrientAverages.vue`: props `averages`, `limits`, `loggedDays`; rows for
  added sugar, fibre and sodium as in `MoreNutrients.vue` plus "Known on :known of :count logged days" and "Days over
  the sodium limit: :over of :count".
- Create: `resources/js/pages/nutrition/Trends.vue`: breadcrumbs Food › Trends; range links 7 days / 30 days / 90 days
  like `weight/Index.vue` (`aria-current`, skeleton while loading); kcal chart and protein chart; fewer than 4 logged
  days → a stat line per chart instead ("Log food on a few more days to see a chart. So far: :kcal kcal a day on
  average over :count days."); no logged days → empty state "No food logged in this range yet." with a Food link; no
  targets → "Set up targets to compare." link to `profile.body.edit`; note "Targets shown are your current targets."
- Modify: `resources/js/pages/nutrition/Index.vue`: header link button "Trends" (`h-11`, `variant="outline"`) before
  My foods.
- Modify: `resources/js/types/nutrition.ts` (`TrendDay`, `TrendAverages`, `FoodTrends`).
- Test: `tests/Feature/Nutrition/FoodTrendsTest.php`, `tests/Unit/Nutrition/FoodTrendRangeTest.php`

**Interfaces:**

- Consumes: `FoodDiary::dailyTotals()` extras and `NutrientLimits::for()` (Task 1); `logMeal` extras.
- Produces: route `food.trends`; `FoodTrends::for(User, FoodTrendRange): FoodTrendsData`; page `nutrition/Trends`.

- [ ] **Step 1: Write the failing tests** (time frozen at `2026-12-25 12:00` UTC, user UTC, profile targets 2,000 kcal
      / 120 g protein; meals: Dec 18 `3000` kcal; Dec 19 `2000` kcal, protein 100, extras `sodium_mg 2500, fibre_g 20,
      added_sugar_g 30`; Dec 21 `1500` kcal, protein 80, `sodium_mg 1500`; Dec 25 `1800` kcal, protein 90, no extras):
    - `it sums a 7-day range`: `GET food.trends?range=7d` → component `nutrition/Trends`; `trends.from '2026-12-19'`,
      `trends.to '2026-12-25'`, 7 `days`, `days.0.kcal 2000`, `loggedDays 3`, `averages.kcal 1767`,
      `averages.proteinG 90.0`, `averages.sodiumMg 2000`, `averages.sodiumDays 2`, `averages.sodiumDaysOver 1`,
      `averages.fibreG 20.0`, `averages.fibreDays 1`, `averages.addedSugarG 30.0`, `targets.kcal 2000`,
      `limits.addedSugarMaxG 50`.
    - `it leaves days without food as gaps`: same request → `days.1` is `{date '2026-12-20', kcal null, proteinG
      null}`.
    - `it defaults to 30 days`: `?range=x` and no range → `trends.range '30d'`, 30 days, `from '2026-11-26'`; `90d` → 90
      days.
    - `it uses the user's today`: user `Asia/Kuala_Lumpur`, now `2026-12-24 17:30` UTC → `trends.to '2026-12-25'`.
    - `it only uses the user's own meals`: another user's meal on Dec 22 → `days` for Dec 22 stays null.
    - `it has no targets without a profile`: no profile → `trends.targets null`, `limits.addedSugarMaxG 50`.
    - `FoodTrendRangeTest` `it starts the range on the right day`: `SevenDays->since(2026-12-25)` is `2026-12-19`,
      `ThirtyDays` `2026-11-26`, `NinetyDays` `2026-09-27`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Nutrition/FoodTrendsTest.php
      tests/Unit/Nutrition/FoodTrendRangeTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the enum, DTOs, service, controller, route, chart, averages, page and header link, with en
      + ms strings; run `php artisan wayfinder:generate --with-form`.
- [ ] **Step 4: Run** the files, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: food trends page with calories, protein and nutrient averages`

### Task 7: Docs, Malay pass and final check

**Files:**

- Modify: `README.md` (Today row: streak, week strip, water; Food row: more nutrients against WHO-based limits, Trends,
  link to `docs/features/water.md`; Reminders row: the water nudge), `CHANGELOG.md` (`[Unreleased]` → Added: water,
  streak and week strip, nutrient totals and limits, Trends, water nudge; Changed: Today's meal list shows two lines,
  the export adds `water.csv` and the new columns).
- Modify: `docs/features/nutrition.md`: new sections "More nutrients and limits" (rules, the limits table with sources
  from the spec, "defaults that cannot harm"), "Logging streak and week strip" (rules, time zone note), "Trends"; Today
  bullet updated; Routes and Tests sections updated.
- Create: `docs/features/water.md` (goal formula and basis, override, undo, cap, nudge, data, routes, tests).
- Modify: `docs/features/reminders.md` ("What users get": the water nudge).
- Modify: `lang/ms.json`: review every key added in Tasks 1–6 for natural Malay (e.g. "Water" → "Air", "glasses" →
  "gelas", "streak" → "berturut-turut"); `lang/en.json` unchanged.
- Test: `tests/Unit/TranslationParityTest.php` (existing)

- [ ] **Step 1: Run** `php artisan test --compact tests/Unit/TranslationParityTest.php`. Expected: PASS before and after
      the Malay edits.
- [ ] **Step 2: Write** the docs and the Malay review.
- [ ] **Step 3: Manual check** by the single designated browser agent only (global CLAUDE.md one-session rule; never in
      parallel): Today, Food and Trends at 360 px in light and dark, keyboard through the water row and the strip, the
      Undo toast; `browser_close` when done.
- [ ] **Step 4: Run** `CI=true composer ci:check`. Expected: exit 0.
- [ ] **Step 5: Commit** `docs: water, streak, nutrient limits and trends`
