# Life3000 M4: Nutrition Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A manual food log: meals (breakfast / lunch / dinner / snack) made of food items with kcal and protein,
carbs and fat, "My foods" (saved foods) for quick re-logging, a day view with totals against the Profile targets, and
Today showing eaten vs target with today's meals.

**Architecture:** A new `app/Modules/Nutrition` module shaped like `Weight` and `Vehicles` (`docs/architecture.md` §3,
§9). Writes go through one `MealWriter` that takes a `MealInput` DTO carrying a `MealSource`, so M5's AI drafts
(`text_ai`, `photo_ai`) save through the same path, as `ServiceRecordWriter` / `ServiceRecordSource` do for receipts.
Totals are a pure service (`DailyTotals`) working on small DTOs; `FoodDiary` loads a user's day and is shared by the
Food page and Today. Every query starts at `$request->user()->meals()` / `savedFoods()`.

**Tech Stack:** PHP 8.5, Laravel 13, Inertia 3, Vue 3.5 + TS, Wayfinder, Tailwind 4, shadcn-vue, PostgreSQL, Pest 5,
Larastan 7, Pint. No new dependencies.

**Spec:** `docs/superpowers/specs/2026-12-21-life3000-design.md` (Nutrition rows of Data model, Food and Today screens,
Goals "logging a meal in < 15 s", build order step 4, Verification). Rules: `docs/architecture.md`.

## Global Constraints

- Everything in `docs/architecture.md` §5–§6 applies: ownership by relation (other user's id → **404**), one
  FormRequest per write, array rules, readonly DTOs with camelCase props, snake_case form fields, `__()`/`$t()` with
  keys in **both** `lang/en.json` and `lang/ms.json`, `useConfirm()` for confirms, WCAG 2.2 AA, 44 px targets, light
  and dark, 390 px and desktop.
- Units (spec: metric, kcal): kcal as integer; protein / carbs / fat in grams as `decimal(5,1)`; quantity as
  `decimal(8,2)`; the day of a meal as `date` cast `immutable_date:Y-m-d`. "Today" is `$user->today()`, never `now()`.
- Ranges (decided here): kcal 0–5,000 per food; each macro 0–1,000 g; quantity 0.01–10,000; 1–30 foods per meal;
  food name ≤ 120 chars; unit ≤ 20; notes ≤ 500; meal date 2000-01-01 … the user's today.
- Meal types and their order: `breakfast`, `lunch`, `dinner`, `snack`.
- Spec anti-goal: no AI numbers are saved without review. M4 writes only `source = manual`; nothing in M4 calls an LLM.
- Commands need Node 26 first on PATH (`$HOME/Library/Application Support/Herd/config/nvm/versions/node/v26.13.1/bin`)
  and `OBJC_DISABLE_INITIALIZE_FORK_SAFETY=YES` before PHP CLI runs.
- Run `php artisan wayfinder:generate --with-form` after adding routes, before `npm run types:check`.
- Gates per task: `composer lint:check`, `composer types:check`, `php artisan test`; front-end tasks add
  `npm run check`, `npm run types:check`.
- **Git:** work on `feat/m4-nutrition` from `develop` (`docs/git-workflow.md`). Commit at the end of each task,
  `<type>: <desc>`, **no AI attribution / Co-Authored-By trailer**. Never push; merging into `develop` and the v0.3.0
  release happen only when Adam says so.

**Spec deviations (decided here, recorded in `docs/features/nutrition.md`):**

1. `meals.eaten_on` (`date`) replaces `eaten_at` (timestamp). Totals are per day of the user's life; a UTC moment
   would need a time-zone conversion in every query and would move meals to another day when the user's zone changes
   (architecture §5.4). The meal type already says when in the day.
2. `meals.client_key` (`uuid`, unique per user) is added. The sheet makes one key when it opens; a double-tapped or
   retried Save finds the existing meal instead of creating a second one ("duplicates impossible", architecture §11).
3. Several meals per meal type per day are allowed: each Save is one meal (one batch of foods), which is what M5
   needs (one source and one photo per meal). The day view groups them by type.
4. `meal_items` kcal and macros are the totals **for the quantity eaten**, not per unit. Blank macros are stored as 0.
5. `saved_foods` carry an explicit serving (`serving_quantity`, `serving_unit`) beside the per-serving kcal / P / C / F.
6. Food rows are posted as `foods[]`, not `items[]`: the global validation attribute `items` already reads
   "services" / "servis" (Vehicles).

**Open decisions for Adam (the plan uses the recommended default; change before Task 1 if needed):**

1. **A meal per Save (several per type per day)** vs one meal per type per day — recommended: per Save (deviation 3),
   because M5 keeps one source and one photo per meal.
2. **No time of day** on a meal (date + meal type only) — recommended: no time; add `eaten_at` later if Insights
   needs it.
3. **Blank macros stored as 0** rather than null ("unknown") — recommended: 0, so totals never need a null case.
4. **Today's thumb-zone action becomes "Log food"** ("Log weight" stays on the weight card and desktop header) —
   recommended: yes, food is logged several times a day.
5. **Tabs: Today · Food · Weight · Car · Settings** (five on the phone bar) — recommended: yes.
6. **Meal type suggestion windows** (04–11 breakfast, 11–16 lunch, 16–18 snack, 18–22 dinner, else snack) —
   recommended as listed in Task 1.

## Review Focus

1. **Logging just after midnight** (00:30 in Kuala Lumpur = 16:30 UTC the day before) → the meal is on the user's new
   day, the Food page and Today open on that day, and tomorrow is refused. → Task 3 `uses the user's own today after
   midnight`, `accepts a meal just after local midnight`; Task 6 `counts meals on the user's own day`.
2. **Numbers as people type them** — kcal "1,200" / "1.200" → 1200; grams "12,5" → 12.5; quantity "0,5" → 0.5 and
   "1,250.5" → 1250.5; but kcal "12.5" → refused (not silently 125). → Task 3 `reads numbers as people type them`,
   `refuses numbers it cannot read`; `tests/Unit/Support/NumberInputTest.php`.
3. **Double-tap or a retried Save on a slow phone network** → one meal with one set of foods, both responses succeed.
   → Task 3 `saves a meal once when posted twice`.
4. **Totals that drift or break past the target** — 0.1 + 0.2 g must show 0.3, not 0.30000000000000004; eating more
   than the target gives a negative "left" and a percent above 100 (shown as "over"), never an error; no profile → no
   "left" at all. → Task 2 `sums without float drift`, `goes negative and past 100% when over the target`, `has no
   remaining without targets`.
5. **An error in the third food row** → the message sits on `foods.2.kcal` and names "calories" (EN) / "kalori" (BM),
   never "services" from the Vehicles attribute table. → Task 3 `names the food row in errors`.

---

### Task 1: Data layer — tables, enums, models, relations

**Files:**

- Create: `database/migrations/2026_12_23_000001_create_meals_table.php`, `…000002_create_meal_items_table.php`,
  `…000003_create_saved_foods_table.php`
- Create: `app/Modules/Nutrition/Models/{Meal,MealItem,SavedFood}.php`, `app/Modules/Nutrition/Enums/{MealType,MealSource}.php`
- Create: `database/factories/{Meal,MealItem,SavedFood}Factory.php`
- Modify: `app/Models/User.php`, `tests/Pest.php` (helper `logMeal`)
- Test: `tests/Feature/Nutrition/NutritionDataTest.php`, `tests/Unit/Nutrition/MealTypeTest.php`

**Interfaces:**

- Produces tables (all with `id`, `timestamps`):
    - `meals`: `user_id` FK cascade, `eaten_on` date, `meal_type` string(10), `source` string(20) default `manual`,
      `photo_path` string null (M5), `notes` string(500) null, `client_key` uuid; **unique(`user_id`, `client_key`)**,
      index(`user_id`, `eaten_on`).
    - `meal_items`: `meal_id` FK cascade, `name` string(120), `quantity` decimal(8,2), `unit` string(20) null, `kcal`
      unsignedInteger, `protein_g` / `carbs_g` / `fat_g` decimal(5,1) default 0, `ai_confidence` decimal(3,2) null (M5).
    - `saved_foods`: `user_id` FK cascade, `name` string(120), `serving_quantity` decimal(8,2) default 1,
      `serving_unit` string(20) null, `kcal` unsignedInteger, `protein_g` / `carbs_g` / `fat_g` decimal(5,1) default 0;
      **unique(`user_id`, `name`)**.
- `enum MealType: string { Breakfast='breakfast'; Lunch='lunch'; Dinner='dinner'; Snack='snack'; public function rank(): int; public static function suggestedAt(CarbonImmutable $localTime): self }`
  — rank 0–3 in that order. Suggestion windows (local clock): 04:00–10:59 Breakfast, 11:00–15:59 Lunch, 16:00–17:59
  Snack, 18:00–21:59 Dinner, otherwise Snack.
- `enum MealSource: string { Manual='manual'; TextAi='text_ai'; PhotoAi='photo_ai' }` (cast on `meals.source`).
- Casts: `eaten_on` `immutable_date:Y-m-d`, `meal_type` / `source` enums, `quantity` / `serving_quantity`
  `decimal:2`, macros `decimal:1`, `ai_confidence` `decimal:2`, `kcal` `integer`.
- `User::meals(): HasMany<Meal, $this>`, `User::savedFoods(): HasMany<SavedFood, $this>`. `Meal`: `user()`,
  `items(): HasMany<MealItem, $this>` ordered by `id`. `MealItem`: `meal()`. `SavedFood`: `user()`.
- `tests/Pest.php`: `logMeal(User $user, string $on, MealType $type, list<array{0: string, 1: int, 2?: float, 3?: float, 4?: float}> $foods): Meal`
  — `[name, kcal, protein, carbs, fat]`, quantity 1, a fresh `client_key`.

- [ ] **Step 1: Failing tests**

```php
// tests/Feature/Nutrition/NutritionDataTest.php
it('deleting a user removes their meals, foods and saved foods', fn () => /* logMeal with 2 foods + SavedFood;
    $user->delete() → meals, meal_items, saved_foods all count 0; another user's meal untouched */);
it('keeps a meal key unique per user', fn () => /* same client_key for users A and B → both saved;
    second A meal with that key → throws UniqueConstraintViolationException */);

// tests/Unit/Nutrition/MealTypeTest.php
it('orders breakfast to snack', fn () => /* rank: Breakfast 0, Lunch 1, Dinner 2, Snack 3 */);
it('suggests a meal type from the local time', fn (string $time, MealType $type) => /* suggestedAt(2026-12-22 $time) */)
    ->with([['03:59', Snack], ['04:00', Breakfast], ['10:59', Breakfast], ['11:00', Lunch], ['15:59', Lunch],
        ['16:00', Snack], ['18:00', Dinner], ['21:59', Dinner], ['22:00', Snack]]);
```

- [ ] **Step 2:** `php artisan test --filter='NutritionData|MealType'` → FAIL (classes missing).
- [ ] **Step 3: Implement** migrations, models (`#[Fillable]`, `#[UseFactory]`, casts, PHPDoc `@property` lists and
      generic relation PHPDoc as in `ServiceRecord`), enums, factories (`client_key` = `fake()->uuid()`), relations,
      `logMeal`.
- [ ] **Step 4:** run → PASS; `composer lint:check && composer types:check` → clean.
- [ ] **Step 5: Commit:** `git commit -m "feat: meal, meal item and saved food tables with models"`

---

### Task 2: Totals — `DailyTotals`

**Files:**

- Create: `app/Modules/Nutrition/Data/{NutritionTotals,DayProgress}.php`, `app/Modules/Nutrition/Services/DailyTotals.php`
- Test: `tests/Unit/Nutrition/DailyTotalsTest.php`

**Interfaces:**

- Consumes: `App\Modules\Profile\Data\DailyTargets(int kcal, int proteinG, int carbsG, int fatG)` (exists).
- Produces (`final readonly`, no Eloquent, so unit tests need no app):
    - `NutritionTotals(int $kcal, float $proteinG, float $carbsG, float $fatG)` with `static zero(): self`.
    - `DayProgress(NutritionTotals $eaten, ?DailyTargets $targets, ?NutritionTotals $remaining, ?int $kcalPercent)`.
    - `DailyTotals::sum(iterable<NutritionTotals> $parts): NutritionTotals` — grams added as whole tenths
      (`(int) round($g * 10)`), then divided by 10, so no float drift.
    - `DailyTotals::progress(NutritionTotals $eaten, ?DailyTargets $targets): DayProgress` — `remaining` = target −
      eaten per field (negative = over, grams rounded to 1 decimal); `kcalPercent` = `round(eaten.kcal / targets.kcal × 100)`,
      **not capped**; both null without targets (and `kcalPercent` null when the kcal target is 0).

- [ ] **Step 1: Failing tests**

```php
it('sums without float drift', /* (100, 0.1, 0.2, 0.3) + (50, 0.2, 0.1, 0.0) → (150, 0.3, 0.3, 0.3);
    ten parts of (10, 0.1, 0.1, 0.1) → proteinG toBe(1.0) */);
it('an empty day is zero', /* sum([]) → (0, 0.0, 0.0, 0.0) */);
it('shows what is left of the targets', /* eaten (1500, 90.5, 180.0, 40.0), targets (2100, 140, 230, 58) →
    remaining (600, 49.5, 50.0, 18.0), kcalPercent 71 */);
it('goes negative and past 100% when over the target', /* eaten (2400, 150.0, 260.0, 70.0) → remaining
    (-300, -10.0, -30.0, -12.0), kcalPercent 114 */);
it('has no remaining without targets', /* targets null → targets null, remaining null, kcalPercent null, eaten kept */);
```

- [ ] **Step 2:** `php artisan test --filter=DailyTotals` → FAIL.
- [ ] **Step 3: Implement** the two DTOs and the service per the rules above.
- [ ] **Step 4:** run → PASS; `composer types:check` clean.
- [ ] **Step 5: Commit:** `git commit -m "feat: daily nutrition totals against targets"`

---

### Task 3: Food day and meals — HTTP

**Files:**

- Create: `app/Modules/Nutrition/routes.php`, `Http/Controllers/{FoodDayController,MealController}.php`,
  `Http/Requests/SaveMealRequest.php`, `Services/{MealWriter,FoodDiary}.php`,
  `Data/{MealInput,MealItemInput,MealData,MealItemData,FoodDay}.php`, `app/Support/NumberInput.php`
- Modify: `app/Concerns/NormalisesInteger.php`, `app/Concerns/NormalisesMoney.php` (delegate to `NumberInput`,
  behaviour unchanged), `app/Modules/Profile/Data/DailyTargets.php` (adds `fromProfile`),
  `Data/NutritionTotals.php` (adds `fromItem`), `lang/en.json`, `lang/ms.json`, `lang/{en,ms}/validation.php`
- Test: `tests/Unit/Support/NumberInputTest.php`, `tests/Feature/Nutrition/FoodDayTest.php`, `tests/Feature/Nutrition/MealTest.php`

**Interfaces:**

- Consumes: Task 1 models / enums / `logMeal`, Task 2 `DailyTotals`, `NutritionTotals`, `DayProgress`.
- Produces:
    - Routes (`web`, `auth`, `verified`; prefix `food`, name `food.`; ids `whereNumber`): `index` GET `/` (query
      `date`), `meals.store` POST `meals`, `meals.update` PUT `meals/{meal}`, `meals.destroy` DELETE `meals/{meal}`.
    - `App\Support\NumberInput` (static, framework-free): `integer(string $value): string` — trim, then a strict
      thousands grouping `/^\d{1,3}([.,\s]\d{3})+$/u` loses its separators (today's `NormalisesInteger` logic);
      `decimal(string $value): string` — trim, then `/^\d{1,3}(,\d{3})+(\.\d+)?$/` drops commas (any number of decimals, as `NormalisesMoney` already does since the M3 follow-up fixes, so the `decimal:0,2` rule, not `numeric`, refuses extra places), else
      `/^\d+,\d{1,2}$/` turns the comma into a dot, else as typed. `NormalisesMoney::money()` becomes "strip `RM` and
      spaces, then `NumberInput::decimal()`".
    - `DailyTargets::fromProfile(?Profile $profile): ?self`; `NutritionTotals::fromItem(MealItem $item): self`.
    - `MealItemInput(string $name, string $quantity, ?string $unit, int $kcal, string $proteinG, string $carbsG, string $fatG)`
      (decimals as strings, blank macros `'0'`); `MealInput(?string $clientKey, string $eatenOn, MealType $mealType, ?string $notes, MealSource $source, list<MealItemInput> $items)`.
    - `MealWriter::create(User $user, MealInput $input): Meal` — one transaction; `$user->meals()->createOrFirst(['client_key' => …], …)`
      (savepoint-safe on Postgres), and foods are added **only when the meal was just created**.
      `MealWriter::update(Meal $meal, MealInput $input): Meal` — updates date, type and notes (never `source` or
      `client_key`) and replaces the foods. **M5 calls `create()` with `MealSource::TextAi` / `PhotoAi`.**
    - `MealItemData(int id, string name, float quantity, ?string unit, int kcal, float proteinG, float carbsG, float fatG)`;
      `MealData(int id, string eatenOn, string mealType, string source, ?string notes, list<MealItemData> items, NutritionTotals totals)`.
    - `FoodDiary::forDay(User $user, CarbonImmutable $day): FoodDay` where `FoodDay(list<MealData> $meals, DayProgress $day)`:
      the user's meals on that date with foods, sorted by `MealType::rank()` then `id`; `day` = `DailyTotals::progress`
      of the summed meal totals against `DailyTargets::fromProfile($user->profile)`.
    - `food.index` renders `nutrition/Index` with `date`, `today`, `previousDate`, `nextDate` (null on today), `meals`,
      `day`, `suggestedMealType` (`MealType::suggestedAt(now in the user's zone)`). `date` is the query value when it
      is a real `Y-m-d` (strict `createFromFormat('!Y-m-d')`, round-trips) between 2000-01-01 and today, else today.
    - `meals.store` / `meals.update` redirect to `food.index` for the meal's day (no `date` query when it is today);
      `meals.destroy` returns `back()`. Toasts `Meal saved.`, `Meal updated.`, `Meal deleted.` (en + ms).

**Validation (`SaveMealRequest`, store and update):** `client_key` required uuid (store only); `eaten_on` required
date, `after_or_equal:2000-01-01`, `before_or_equal:` user's today; `meal_type` required `Rule::enum(MealType::class)`;
`notes` nullable max 500; `foods` required array min 1 max 30; `foods.*.name` required string max 120 (trimmed, runs
of spaces collapsed); `foods.*.quantity` required numeric 0.01–10,000 via `NumberInput::decimal`; `foods.*.unit`
nullable max 20; `foods.*.kcal` required integer 0–5,000 via `NumberInput::integer`; `foods.*.protein_g|carbs_g|fat_g`
nullable numeric 0–1,000 via `NumberInput::decimal`. `meal()` reads the route meal through
`$this->user()->meals()->findOrFail()` (404). Attribute names (en / ms): `eaten_on` "date" / "tarikh", `meal_type`
"meal" / "waktu makan", `foods` "foods" / "makanan", `foods.*.name` "food" / "makanan", `foods.*.quantity` "quantity" /
"kuantiti", `foods.*.unit` "unit" / "unit", `foods.*.kcal` "calories" / "kalori", `foods.*.protein_g` "protein" /
"protein", `foods.*.carbs_g` "carbs" / "karbohidrat", `foods.*.fat_g` "fat" / "lemak". Custom
`eaten_on.before_or_equal`: "The date can't be in the future." (en + ms, as `measured_on`).

- [ ] **Step 1: Failing tests** (`beforeEach`: `withoutVite()`, `travelTo('2026-12-22 04:00:00')` = 12:00 in KL;
      `MealTest` has a file-local `mealPayload(array $overrides = [])` with a fresh uuid, today, `lunch`, one food)

```php
// NumberInputTest
it('reads whole numbers with thousands separators', /* '1,200' '1.200' '1 200' → '1200'; ' 650 ' → '650'; '12.5' → '12.5' */);
it('reads decimals with a comma or thousands', /* '12,5' → '12.5'; '0,5' → '0.5'; '1,250.5' → '1250.5'; '1,000' → '1000'; '7.25' → '7.25' */);

// FoodDayTest
it('shows a day of meals with totals against the targets', /* profile 2100/140/230/58; today breakfast [Roti canai 360, 7.5, 45, 16.5],
    lunch [Nasi lemak 650, 18, 80, 28], [Teh tarik 120, 3, 20, 3.5]; yesterday dinner 800 →
    component nutrition/Index, meals count 2, meals.0.mealType 'breakfast', meals.1.totals.kcal 770, day.eaten.kcal 1130,
    day.eaten.proteinG 28.5, day.remaining.kcal 970, day.kcalPercent 54, date '2026-12-22', previousDate '2026-12-21', nextDate null */);
it('opens another day and falls back to today for a bad date', /* ?date=2026-12-21 → yesterday's meal, nextDate '2026-12-22';
    '2026-12-23', 'nonsense', '2026-02-30', '1999-12-31' → date '2026-12-22' */);
it("uses the user's own today after midnight", /* travelTo('2026-12-21 16:30:00') → date '2026-12-22', suggestedMealType 'snack';
    at 04:00 UTC → 'lunch' */);
it('has no remaining without a body profile', /* no profile, one meal 500 → day.targets null, day.remaining null, day.eaten.kcal 500 */);
it("never shows another user's meals", /* B's meal today → A's meals [] and day.eaten.kcal 0 */);

// MealTest
it('logs a meal with its foods', /* foods [{name ' Nasi  lemak ', quantity '1', unit 'plate', kcal '650', protein_g '18', carbs_g '80', fat_g '28'},
    {name 'Teh tarik', quantity '1', kcal '120'}] → redirect route('food.index'); source manual; item 0 name 'Nasi lemak',
    quantity '1.00', unit 'plate'; Teh tarik protein_g '0.0' */);
it('reads numbers as people type them', /* dataset on one food: kcal '1,200' → 1200; kcal '1.200' → 1200; quantity '0,5' → '0.50';
    quantity '1,250.5' → '1250.50'; protein_g '12,5' → '12.5' */);
it('refuses numbers it cannot read', /* kcal '12.5', kcal '6000', protein_g '-1', quantity '0' → error on that foods.0.* field; no meal */);
it('saves a meal once when posted twice', /* same payload (same client_key) twice → both redirect with no errors; 1 meal, 2 items */);
it('accepts a meal just after local midnight', /* travelTo('2026-12-21 16:30:00'): eaten_on '2026-12-22' saved;
    '2026-12-23' → error eaten_on "The date can't be in the future." */);
it('names the food row in errors', /* foods [ok, ok, {name 'Kuih', quantity '1', kcal ''}] → error key foods.2.kcal containing
    'calories'; same with user locale ms → 'kalori'; message contains neither 'services' nor 'servis' */);
it('refuses an empty meal, an unknown type and a missing key', /* foods [] → foods; meal_type 'brunch' → meal_type; no client_key → client_key */);
it('edits a meal and replaces its foods', /* logMeal today lunch 2 foods; PUT {eaten_on '2026-12-21', meal_type dinner, foods [one]} →
    redirect route('food.index', ['date' => '2026-12-21']); dinner, 1 item, client_key and source unchanged */);
it('deletes a meal with its foods', /* destroy → meal and items gone */);
it('cannot reach another user meal', /* update and destroy of B's meal → 404; B's meal unchanged */);
```

- [ ] **Step 2:** `php artisan test --filter='NumberInput|FoodDay|MealTest'` → FAIL.
- [ ] **Step 3: Implement** `NumberInput` and the two concern delegations, DTOs, `MealWriter`, `FoodDiary`, request,
      controllers, routes, strings and attribute names. Nested `foods.*` values are normalised in
      `prepareForValidation()` the way `SaveServiceRecordRequest` handles `items.*.cost`.
- [ ] **Step 4:** run → PASS, plus `php artisan test --filter='ServiceRecord|OdometerReading|VehicleTest'` (the
      delegated concerns) → PASS; `php artisan wayfinder:generate --with-form`; lint, types → clean.
- [ ] **Step 5: Commit:** `git commit -m "feat: food day page and meal logging"`

---

### Task 4: My foods (saved foods) — HTTP

**Files:**

- Create: `app/Modules/Nutrition/Http/Controllers/SavedFoodController.php`, `Http/Requests/SaveSavedFoodRequest.php`,
  `Data/SavedFoodData.php`
- Modify: `app/Modules/Nutrition/routes.php`, `FoodDayController::index` (adds `savedFoods`), lang files
- Test: `tests/Feature/Nutrition/SavedFoodTest.php`

**Interfaces:**

- Consumes: Task 3 routes group, `NumberInput`.
- Produces:
    - Routes in the Task 3 `food` group: `food.saved.store` POST `saved-foods`, `food.saved.update` PUT
      `saved-foods/{savedFood}`, `food.saved.destroy` DELETE `saved-foods/{savedFood}` (paths `/food/saved-foods…`).
      All `back()`.
    - `SavedFoodData(int id, string name, float servingQuantity, ?string servingUnit, int kcal, float proteinG, float carbsG, float fatG)`.
    - `food.index` prop `savedFoods: list<SavedFoodData>` — all of the user's, ordered by `lower(name)`.
    - Deleting a saved food never touches logged meals (foods are copied into a meal, not linked).

**Validation (`SaveSavedFoodRequest`, store and update):** `name` required max 120 (trimmed, spaces collapsed),
`Rule::unique('saved_foods', 'name')->where('user_id', …)->ignore(<the edited food>)` with the request-level message
"You already have a food with this name." (in `messages()`, not the global `custom` table, which service types share);
`serving_quantity` required numeric 0.01–10,000 via `NumberInput::decimal`; `serving_unit` nullable max 20; `kcal`
required integer 0–5,000 via `NumberInput::integer`; `protein_g|carbs_g|fat_g` nullable numeric 0–1,000 (blank → 0).
Attributes (en / ms): `serving_quantity` "serving size" / "saiz hidangan", `serving_unit` "unit" / "unit", `kcal`
"calories" / "kalori", `protein_g` "protein" / "protein", `carbs_g` "carbs" / "karbohidrat", `fat_g` "fat" / "lemak".
Toasts `Saved to My foods.`, `My food updated.`, `Removed from My foods.` (en + ms).

- [ ] **Step 1: Failing tests**

```php
it('saves a food for quick logging', /* {name 'Teh tarik', serving_quantity '1', serving_unit 'cup', kcal '120', protein_g '3',
    carbs_g '20,5', fat_g ''} → carbs_g '20.5', fat_g '0.0'; food.index savedFoods.0 == {id, name 'Teh tarik', servingQuantity 1,
    servingUnit 'cup', kcal 120, proteinG 3, carbsG 20.5, fatG 0} */);
it('lists saved foods by name', /* 'teh tarik', 'Kopi O', 'Nasi lemak' → names in order Kopi O, Nasi lemak, teh tarik */);
it('refuses a duplicate name but keeps its own on edit', /* second 'Teh tarik' → error name 'You already have a food with this name.';
    PUT same food, same name, kcal 130 → saved */);
it('deleting a saved food keeps logged meals', /* logMeal with 'Teh tarik'; destroy saved food → meal item still there */);
it('cannot reach another user saved food', /* update, destroy of B's → 404; B's food never in A's savedFoods */);
```

- [ ] **Step 2:** `php artisan test --filter=SavedFood` → FAIL.
- [ ] **Step 3: Implement** controller (`$request->user()->savedFoods()->findOrFail($id)`), request, DTO, routes, prop,
      strings.
- [ ] **Step 4:** run → PASS; Wayfinder regenerate; lint, types, full `php artisan test` → clean.
- [ ] **Step 5: Commit:** `git commit -m "feat: saved foods for quick re-logging"`

---

### Task 5: Food page

**Files:**

- Create: `resources/js/types/nutrition.ts`, `resources/js/lib/nutrition.ts`, `resources/js/pages/nutrition/Index.vue`,
  `resources/js/components/nutrition/{NutritionSummary,DayNav,MealSection,MealForm,FoodRow,SavedFoodsSheet}.vue`
- Modify: `resources/js/lib/navigation.ts` (`{ title: 'Food', href: food index, icon: Utensils }` between Today and
  Weight), `lang/en.json`, `lang/ms.json`

**Interfaces:**

- Consumes: props and routes from Tasks 3–4 (Wayfinder actions under
  `@/actions/App/Modules/Nutrition/Http/Controllers/*`), `useConfirm`, `SaveButton`, `useSaveState`,
  `ThumbZoneAction`, `Sheet`, `formatDate`.
- Produces: TS types mirroring every Task 2–4 DTO (`MealType`, `MealSource`, `NutritionTotals`, `DailyTargets`,
  `DayProgress`, `MealItem`, `Meal`, `SavedFood`); `NutritionSummary` (props `day: DayProgress`, `compact?: boolean`)
  for Task 6; in `lib/nutrition.ts`:
    - `MEAL_TYPES: readonly MealType[]` in rank order;
    - `newClientKey(): string` — a v4 UUID from `crypto.getRandomValues` (**not** `crypto.randomUUID`, which needs a
      secure context, and Herd serves `http://life3000.test`);
    - `foodFromSaved(food: SavedFood, servings: number): FoodDraft` — quantity `servings × servingQuantity` (2 dp),
      kcal rounded, grams to 1 dp; name and unit copied. `FoodDraft` = the posted row as strings.

**Screens (mobile first):**

- **Index:** `DayNav` (previous / "Today" or the formatted date / next, next disabled on today; `<Link>` with the
  `date` query, labelled buttons). `NutritionSummary`. Four `MealSection`s in `MEAL_TYPES` order: title, section kcal,
  one row per meal (food names joined, kcal); tap a row → `MealForm` in a `Sheet` to edit (Delete inside, through
  `useConfirm` danger "Delete this meal?"); "Add" on a section → new meal of that type. A thumb-zone "Log food" opens
  a new meal with `suggestedMealType`; the page opens it on load when the hash is `#add-food` (Today's link), then
  clears the hash. "My foods" opens `SavedFoodsSheet`. No optimistic update: totals come from the server; the sheet
  closes on success.
- **`MealForm`:** date (`type="date"`, `max=today`), meal type as four radio buttons (44 px), "My foods" chips (a
  filter box when there are more than 8) — a tap adds a row via `foodFromSaved(food, 1)`; `FoodRow`s; "Add food";
  notes behind "More"; a live kcal total; `SaveButton`. A new meal gets `newClientKey()` once when the sheet opens and
  keeps it for every retry of that sheet.
- **`FoodRow`:** name and kcal (`inputmode="numeric"`) always visible; quantity (`inputmode="decimal"`), unit and
  P / C / F (`inputmode="decimal"`) under a disclosure that opens itself when one of its fields has an error. Errors
  from `foods.N.*` shown beside the field. Remove (icon button with `aria-label`) and "Save to My foods" (posts the
  row as one serving to `food.saved.store`; its errors shown in the row).
- **`SavedFoodsSheet`:** the list with edit in place and delete through `useConfirm` ("Remove :name from My foods?"),
  and an add form.
- **`NutritionSummary`:** an SVG kcal ring (`role="img"`, `aria-label` "1,130 of 2,100 kcal"), drawn up to 100 %, with
  text "970 kcal left" or "300 kcal over" (text, never colour alone; ≥ 4.5:1 in light and dark); three P / C / F bars
  ("28.5 / 140 g"). Without targets: the eaten numbers and a "Set up your targets" link.

- [ ] **Step 1:** Types, `lib/nutrition.ts`, nav entry, `NutritionSummary`, `DayNav`, `Index.vue` with `MealSection`.
      Check the bottom bar holds five tabs at 390 px in BM ("Hari ini", "Makanan", "Berat badan", "Kereta",
      "Tetapan") without truncating a label or dropping a target below 44 px.
- [ ] **Step 2:** `MealForm` and `FoodRow`, wired to `food.meals.store` / `update` / `destroy`.
- [ ] **Step 3:** `SavedFoodsSheet`, the chips and "Save to My foods".
- [ ] **Step 4:** All new strings in `lang/en.json` and `lang/ms.json` (keys sorted; meal types Breakfast / Sarapan,
      Lunch / Makan tengah hari, Dinner / Makan malam, Snack / Snek, Food / Makanan, My foods / Makanan saya);
      `php artisan test --filter=TranslationParity` → PASS.
- [ ] **Step 5:** `npm run check && npm run types:check && npm run build` → PASS.
- [ ] **Step 6: Commit:** `git commit -m "feat: food page with meal sheet and my foods"`

---

### Task 6: Today, docs, full check

**Files:**

- Create: `docs/features/nutrition.md`
- Modify: `app/Http/Controllers/TodayController.php`, `resources/js/pages/Dashboard.vue`, `tests/Feature/DashboardTest.php`,
  `README.md`, `CHANGELOG.md` (`[Unreleased]`), `docs/architecture.md` (§2 tree adds `Nutrition/`, related link; §10
  Nutrition moves from planned to built and names `MealWriter::create` + `MealSource` as M5's entry point; §11 adds
  "meal day as a date" and "client key for non-unique writes")

**Interfaces:**

- Consumes: `FoodDiary::forDay`, `NutritionSummary`, `food.index`.
- Produces: Today props — `targets` is replaced by `day: DayProgress` (targets inside it), plus `meals: list<MealData>`
  (today's). Everything else unchanged.

- [ ] **Step 1: Failing tests** (`DashboardTest`; existing `targets.*` assertions become `day.targets.*`, and
      `where('targets', null)` becomes `where('day.targets', null)`):

```php
it('shows what was eaten today against the targets', /* travelTo 04:00 UTC; profile 2100; today breakfast 360 + lunch 650 + 120;
    yesterday dinner 800 → day.eaten.kcal 1130, day.remaining.kcal 970, day.kcalPercent 54, meals count 2, meals.0.mealType 'breakfast' */);
it("counts meals on the user's own day", /* travelTo('2026-12-21 16:30:00'): meal on 2026-12-22 counted, meal on 2026-12-21 not */);
it("never counts another user's meals", /* B's meal today → A's day.eaten.kcal 0, meals [] */);
```

- [ ] **Step 2:** Implement the controller props (via `FoodDiary`) and the Today card "Food today":
      `NutritionSummary`, the meals as "Breakfast · Roti canai · 360 kcal" lines, a link to Food. Without a profile the
      card keeps "Set up your targets" and still shows what was eaten. The thumb-zone action becomes "Log food"
      (`food.index` + `#add-food`); "Log weight" stays on the Latest weight card and the desktop header. Run tests →
      PASS.
- [ ] **Step 3:** Docs: `docs/features/nutrition.md` (what users can do, how numbers are read, the totals rule, the
      six spec deviations above, data, routes, tests, what M5 adds), README feature list, CHANGELOG `[Unreleased]` →
      Added, architecture updates.
- [ ] **Step 4: Full verification:** `composer ci:check && npm run build` → all green. Then **one** Playwright session
      (reuse an open one; never a second), 390 px and 1280 px, light + dark, EN + BM: set targets → Food tab → log
      breakfast with kcal "1,200" → save "Teh tarik" to My foods from its row → add it to lunch from the chips → totals
      and ring update → pass the target and read "over" → a bad kcal in the third row shows beside that row → edit a
      meal's type → delete a meal with confirm → previous day and back → Today shows the ring and the meals, and
      "Log food" opens the sheet. Screenshot `docs/screenshots/food-mobile.png`. `browser_close` at the end.
- [ ] **Step 5: Commit:** `git commit -m "feat: food on Today, and nutrition docs"`

---

## Execution order

Tasks 1 → 2 → 3 → 4 → 5 → 6, sequential: each consumes the previous task's models, DTOs or props. Task 2 depends on
nothing in Task 1 and can run beside it.

## Next plans (not in this one)

M5 LLM layer (meal text / photo → an editable draft in `MealForm`, saved through `MealWriter::create` with
`MealSource::TextAi` / `PhotoAi`, `meals.photo_path` and `meal_items.ai_confidence`; receipt scan for Vehicles) ·
M6 Reminders (opt-in meal-log nudges) · M7 Insights + chat (daily totals from `DailyTotals`).
