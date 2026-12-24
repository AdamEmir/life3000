# Quick wins Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a weight goal date estimate, an "Export my data" download and PWA home-screen shortcuts.

**Architecture:** The estimate is a pure PHP service in the Weight module (least-squares fit, no AI, nothing stored),
shown on the Weight page and Today through one Vue component. The export is a new `Account` module: a Settings page
"Your data" and a password-confirmed GET that builds a ZIP of CSVs in a temp file and streams it. Shortcuts are manifest
entries pointing at the existing `#add-food` / `#log-weight` hash handlers.

**Tech Stack:** Laravel 13, PHP 8.5 (ext-zip), Inertia 3 + Vue 3.5 TS, Tailwind 4, shadcn-vue, Pest v4, PostgreSQL.

**Spec:** `docs/superpowers/specs/2026-12-25-quick-wins-design.md`

## Global Constraints

- English first; every new UI string also goes into `lang/ms.json` (the parity test needs both files).
- WCAG 2.2 AA: 44 px targets (`h-11` / `min-h-11`), visible focus, text not colour alone.
- PHPDoc on every public method; DTOs (readonly classes in the module's `Data/`) for props, not arrays.
- Modules in `app/Modules/<Name>/` with their own `routes.php` (auto-loaded by `ModuleServiceProvider`).
- Every query is scoped to the signed-in user; no other user's rows ever appear.
- Time: "today" is `$user->today()` (user time zone); app time zone stays UTC. Tests that depend on now freeze time.
- The export never contains password hashes, remember tokens, 2FA secrets or recovery codes, passkeys, push
  subscription endpoints or keys, session data, file paths, client keys or another user's rows.
- CSV cells that are text and start with `=`, `+`, `-`, `@`, tab or carriage return are prefixed with `'` (no formula
  injection when opened in Excel). Numbers are never prefixed.
- CSV: UTF-8 with a BOM, comma separator, header row, ISO dates (`Y-m-d`), timestamps in the user's time zone as
  `Y-m-d H:i:s`, dot decimals.
- The estimate wording stays neutral and encouraging; it never shames.
- Commit format `<type>: <short description>`; no AI attribution lines.
- Checks before each commit: the task's tests, the full suite, `vendor/bin/phpstan`, `vendor/bin/pint`,
  `npx vp check --fix resources`, `npm run types:check`.

## Review Focus

1. A food named `=HYPERLINK("http://x","click")` or `-5 kg` exported to CSV stays text in Excel → Task 2 test
   `it neutralises formula-like text`.
2. Malay text and emoji in a meal name (`Nasi lemak 🌶️ pedas`) survive the export, and the file starts with a BOM →
   Task 2 test `it writes UTF-8 with a BOM`.
3. A brand-new user with no data downloads a valid ZIP of header-only CSVs → Task 2 test `it exports an empty account`.
4. A weigh-in older than 28 days (a big old drop) does not change the estimate → Task 1 test `it ignores entries older
   than 28 days`.
5. A user in Asia/Kuala_Lumpur at 01:00 local (17:00 UTC the day before) gets the window from their own today → Task 1
   test `it uses the user's today`.

---

### Task 1: Goal date estimate

**Files:**

- Create: `app/Modules/Weight/Enums/GoalStatus.php`: string enum `NoGoal = 'no_goal'`, `NotEnoughData =
  'not_enough_data'`, `Reached = 'reached'`, `Steady = 'steady'`, `Away = 'away'`, `OnTrack = 'on_track'`, `Far =
  'far'`.
- Create: `app/Modules/Weight/Data/GoalEstimate.php`: readonly `status: GoalStatus`, `goalKg: ?float`, `date: ?string`
  (`Y-m-d`, only for `OnTrack`), `weeklyKg: ?float` (fitted slope × 7, 2 decimals; null for NoGoal / NotEnoughData /
  Reached), `tooFast: bool`.
- Create: `app/Modules/Weight/Services/GoalEstimator.php`: `estimate(User $user): GoalEstimate`.
- Modify: `app/Modules/Weight/Http/Controllers/WeightEntryController.php` (`index`): prop `goalEstimate`.
- Modify: `app/Http/Controllers/TodayController.php`: prop `goalEstimate`.
- Create: `resources/js/components/weight/GoalEstimateLine.vue` (props: `estimate`, `showSetGoal: boolean`).
- Modify: `resources/js/pages/weight/Index.vue` (under the latest weight / change), `resources/js/pages/Dashboard.vue`
  (one line in the weight card), the TS types for the new prop.
- Test: `tests/Feature/Weight/GoalEstimateTest.php`

**Algorithm (exact):**

1. No `profile.goal_weight_kg` → `NoGoal`.
2. Latest entry (any date) within 0.5 kg of the goal → `Reached`.
3. Window: the user's entries with `measured_on` from `today − 27 days` to `today`. Fewer than 4 entries, or fewer than
   14 days between the first and last entry → `NotEnoughData`.
4. Least-squares fit of weight (kg) against x = days since the window's first entry → slope `b` kg/day, fitted value
   at the last entry `f`.
5. `|b| < 0.01` → `Steady`. `b` pointing away from the goal (sign of `b` ≠ sign of `goal − f`) → `Away`.
6. `days = ceil(round((goal − f) / b, 6))` (the rounding stops float noise such as 49.0000001 becoming 50); `days > 730` → `Far`; else `OnTrack` with `date = last entry date + days`.
7. `tooFast = |b × 7| > 0.01 × latest weight` (for Steady/Away/OnTrack/Far; false otherwise).

**Copy (exact; dates formatted in the page locale with `formatDate`):**

- OnTrack: "At your current pace you'll reach :goal kg around :date."
- Far: "At your current pace your goal is more than 2 years away."
- NotEnoughData: "Log a few more days to see an estimate."
- Away: "You're moving away from your goal."
- Steady: "Your weight is steady."
- Reached: "You've reached your goal."
- tooFast (extra sentence): "That's faster than the usual safe pace."
- NoGoal on the Weight page only: a link "Set a goal weight" to `profile.body.edit`. Today shows nothing for NoGoal.

**Interfaces:**

- Produces: `GoalEstimator::estimate(User): GoalEstimate`; prop `goalEstimate` on `weight/Index` and `Dashboard`.

- [ ] **Step 1: Write the failing tests** (freeze time at `2026-01-01 12:00` UTC unless stated; user time zone UTC):
    - `it estimates a date when on track`: goal 75; entries on Dec 11, 18, 25, Jan 1 at 80.0, 79.5, 79.0, 78.5 → status
      `on_track`, date `2026-02-19`, weeklyKg `-0.5`, tooFast false.
    - `it flags a pace that is too fast`: goal 70; 80.0, 78.5, 77.0, 75.5 on the same dates → `on_track`, date
      `2026-01-27`, tooFast true.
    - `it works for a weight-gain goal`: goal 85; 80.0, 80.5, 81.0, 81.5 → `on_track`, date `2026-02-19`.
    - `it says when the goal is more than 2 years away`: goal 60; 80.000, 79.895, 79.790, 79.685 (0.015 kg/day) → `far`.
    - `it says moving away`: goal 75; 80.0, 80.5, 81.0, 81.5 → `away`.
    - `it says steady`: goal 75; all 80.0 → `steady`.
    - `it says reached`: goal 75; one entry 75.3 → `reached`.
    - `it needs enough data`: 3 entries → `not_enough_data`; 4 entries spanning 10 days → `not_enough_data`.
    - `it returns no goal`: no goal weight → `no_goal`.
    - `it ignores entries older than 28 days`: the on-track data plus an entry on Nov 1 at 95.0 → same result as
      on-track.
    - `it uses the user's today`: user time zone `Asia/Kuala_Lumpur`, now `2025-12-31 17:00` UTC (Jan 1 01:00 local),
      on-track entries → date `2026-02-19`.
    - `it only uses the user's own entries`: another user's entries in the window change nothing.
    - `it passes the estimate to the weight page and Today`: both Inertia props have `goalEstimate.status`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Weight/GoalEstimateTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the enum, DTO, service, props, component and both page placements, with en + ms strings.
- [ ] **Step 4: Run** the file, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: weight goal date estimate on the weight page and Today`

### Task 2: Export my data

**Files:**

- Create: `app/Modules/Account/routes.php`: in `web`, `auth`, `verified`:
    - `GET settings/data` → `DataExportController@edit`, name `account.data.edit`, renders `settings/Data`;
    - `GET settings/data/export` → `DataExportController@download`, name `account.data.export`, middleware
      `RequirePassword::class` and `throttle:6,1`.
- Create: `app/Modules/Account/Http/Controllers/DataExportController.php`.
- Create: `app/Modules/Account/Services/DataExport.php`: `build(User $user): string` returns the path of a temp ZIP;
  the controller returns `response()->download($path, $name)->deleteFileAfterSend()`, `$name` =
  `life3000-export-{user today Y-m-d}.zip`.
- Create: `app/Modules/Account/Support/CsvWriter.php`: writes rows with the BOM and the formula guard (Global
  Constraints).
- Create: `resources/js/pages/settings/Data.vue`: heading "Your data", text "Download everything you've logged as
  spreadsheets (CSV) in one ZIP file. Photos and AI insights aren't included.", a plain `<a>` (not an Inertia link, so
  the browser downloads) styled as a button: "Download my data".
- Modify: `resources/js/layouts/settings/Layout.vue`: nav item "Your data" → `account.data.edit` (Wayfinder action).
- Test: `tests/Feature/Account/DataExportTest.php`

**ZIP contents (one CSV each, header row always present):**

`meals.csv` (one row per food: meal date, meal type, food name, portion/servings fields the model has, kcal, protein,
carbs, fat, sugar, added sugar, fibre, sodium, source, meal created at), `my-foods.csv`, `weight.csv`,
`body-profile.csv` (profile fields plus the computed daily targets), `cars.csv`, `odometer.csv`, `services.csv` (one row
per service item with the record's date, car name, odometer, workshop, item, cost), `service-schedules.csv`,
`reminders.csv`. Columns come from each model's own data columns, minus: `id` of other tables (keep a row's own `id`
only where another file refers to it), `user_id`, anything ending `_path`, `client_key`, draft ids, and the model's
`$hidden`.

**Interfaces:**

- Consumes: the user's relations (meals with items, saved foods, weight entries, profile + `TargetCalculator`, vehicles
  with odometer readings, service records with items, schedules, reminder preferences). Read the models for exact
  relation names.
- Produces: routes `account.data.edit`, `account.data.export`.

- [ ] **Step 1: Write the failing tests:**
    - `it asks for the password first`: GET export without a confirmed session → redirect to `password.confirm`.
    - `it downloads a ZIP with every file` (time frozen at `2026-01-01 12:00` UTC): with data in each area and a confirmed session → 200, `Content-Disposition`
      filename `life3000-export-2026-01-01.zip`; the ZIP has exactly the nine files; `meals.csv` has the food's name
      and kcal.
    - `it exports an empty account`: a new user → nine files, each with only the header row.
    - `it neutralises formula-like text`: food names `=HYPERLINK("http://x","click")` and `-5 kg` are written as
      `'=HYPERLINK(...)` and `'-5 kg`; a kcal of `-0` or a negative number is not prefixed.
    - `it writes UTF-8 with a BOM`: `meals.csv` starts with `\xEF\xBB\xBF` and contains `Nasi lemak 🌶️ pedas` intact.
    - `it never exports another user's data or secrets`: another user's meal name is absent from every file; the
      user's password hash, `two_factor_secret`, a push subscription endpoint, a photo path and a client key are absent.
    - `it uses the user's time zone`: a meal created at `2025-12-31 17:30` UTC for an `Asia/Kuala_Lumpur` user shows
      `2026-01-01 01:30:00`.
    - `it shows the Your data page`: GET `settings/data` renders `settings/Data`.
    - `it is throttled`: the 7th download within a minute → 429.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Account/DataExportTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement**, with en + ms strings; run `php artisan wayfinder:generate --with-form`.
- [ ] **Step 4: Run** the file, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: export my data as a ZIP of spreadsheets`

### Task 3: Home-screen shortcuts and docs

**Files:**

- Modify: `public/manifest.webmanifest`: add `shortcuts`:
    - `{ "name": "Log food", "short_name": "Log food", "url": "/food#add-food" }`
    - `{ "name": "Log weight", "short_name": "Log weight", "url": "/weight#log-weight" }`
    - `{ "name": "Today", "short_name": "Today", "url": "/dashboard" }`
    - each with `icons: [{ "src": "/icons/shortcut-96.png", "sizes": "96x96", "type": "image/png" }]`.
- Create: `public/icons/shortcut-96.png`: a 96×96 copy of `icon-192.png` (`sips -z 96 96`).
- Modify: `public/sw.js`: bump `CACHE` only if the service worker caches the manifest (check; otherwise leave it).
- Modify: `README.md` (Weight row: goal date estimate; a "Your data" row; Installable PWA row: shortcuts),
  `CHANGELOG.md` ([Unreleased] → Added), `docs/features/weight.md` (the estimate rules in plain words).
- Test: `tests/Feature/PwaTest.php`

- [ ] **Step 1: Write the failing test** `it offers home-screen shortcuts`: the manifest JSON has three shortcuts with
      the names and URLs above; each URL's path (without the hash) answers 200 for a signed-in verified user; each icon
      file exists and is 96×96 (`getimagesize`).
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/PwaTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the manifest, icon and docs.
- [ ] **Step 4: Run** `CI=true composer ci:check`. Expected: exit 0.
- [ ] **Step 5: Commit** `feat: home-screen shortcuts and docs for the quick wins`
