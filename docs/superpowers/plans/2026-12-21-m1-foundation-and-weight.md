# Life3000 M1–M2: Foundation + Weight Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn the fresh Vue starter kit into Life3000's base — Postgres, English/Malay, per-user time zone, mobile shell
with bottom tabs, installable PWA — and ship the first module end to end: weight log with trend chart, plus body
profile and daily calorie/macro targets.

**Architecture:** Laravel 13 + Inertia 3 + Vue 3.5 (`<script setup lang="ts">`) starter kit. Feature code lives in
`app/Modules/<Module>/` (Models, Http/Controllers, Http/Requests, Data, Services, `routes.php`), loaded by one
`ModuleServiceProvider`; migrations/factories stay in Laravel's standard `database/` folders. Vue pages under
`resources/js/pages/<module>/`, typed routes from Wayfinder (`@/routes`, `@/actions/...`).

**Tech Stack:** PHP 8.5, Laravel 13, Fortify, Inertia 3, Vue 3.5 + TS, Vite+ 8, Wayfinder, Tailwind 4, shadcn-vue,
PostgreSQL, Pest 5, Larastan 7, Pint, `laravel-vue-i18n` 2.9, `vue-chartjs` 5.3 + `chart.js` 4.6, `sweetalert2` 11.26.

**Spec:** `docs/superpowers/specs/2026-12-21-life3000-design.md`

## Global Constraints

- Project root `~/Herd/life3000`, site `http://life3000.test`, `APP_NAME=Life3000`.
- Shell PATH: `$HOME/Library/Application Support/Herd/config/nvm/versions/node/v26.13.1/bin` first (Node 26); `php` = 8.5.
  Prefix PHP CLI runs with `OBJC_DISABLE_INITIALIZE_FORK_SAFETY=YES`.
- DB like eps: `pgsql`, `localhost:5432`, user `adamemir`, no password; app DB `life3000`, test DB `life3000_test` (`.env.testing`).
- Every user-facing string goes through translation (`$t('…')` in Vue, `__('…')` in PHP) with keys in **both** `lang/en.json` and `lang/ms.json`.
- Metric only: kg, cm, kcal, g. Weight stored as `decimal(5,2)`.
- "Today" means today in `users.timezone` (IANA name, default `Asia/Kuala_Lumpur`); `config('app.timezone')` stays `UTC`.
- Every query of user data goes through the owner relation (`$request->user()->weightEntries()->findOrFail($id)`) → another user's id is **404**.
- PHP: readonly DTOs in `Data/`, enums for fixed sets, PHPDoc on every new public method, model and DTO; no `dd()`/`dump()`.
- Confirms use SweetAlert2 via `useConfirm()` (Task 3), never `window.confirm`. Toasts keep the starter kit's sonner flash.
- WCAG 2.2 AA: labelled inputs, icon buttons with `aria-label`, contrast ≥ 4.5:1, `aria-current="page"` on active nav.
- Checks at 390 px and desktop, light and dark.
- Pest 5 (installed by the starter kit; Adam's global note says v4 — keep 5, it is the current release). New tests are Pest functions, not PHPUnit classes.
- Gates per task: `composer lint:check`, `composer types:check`, `php artisan test`, `npm run check`, `npm run types:check`.
- **Git:** Adam approved local commits for this build (2026-12-21): commit at the end of each task, Conventional style `<type>: <desc>`, **no AI attribution / Co-Authored-By trailer**, never push.
- **Latest versions:** every Composer and npm dependency at its latest release (majors included) unless the latest is incompatible with another latest package — then the newest compatible one, recorded in the report.
- **Translations in parallel work:** add new keys to `lang/en.json` and `lang/ms.json` (create them if missing), keys sorted alphabetically; parallel branches are merged by key union.
- Wayfinder output (`resources/js/actions`, `resources/js/routes`, `resources/js/wayfinder`) is git-ignored: run `php artisan wayfinder:generate --with-form` after adding routes and before `npm run types:check`.
- Each implementer works in its own git worktree with its own `.env.testing` database (given in the dispatch); never touch another worktree or the `life3000_test` DB from a worktree.

## Review Focus

1. **Late-night / cross-timezone entries** — a Kuala Lumpur user logging at 00:30 local (16:30 UTC the day before) gets _today's_ local date as default and passes "not in the future"; a NZ user likewise. → Task 1 test `today follows the user timezone`, Task 5 test `accepts today in the user timezone`.
2. **Double tap on Save on a slow phone** — two identical posts for the same day leave one row, not two. → Task 5 test `saving twice for the same day keeps one entry`.
3. **Decimal comma** — "72,5" (common on some keyboards) is read as 72.5, not rejected or saved as 72. → Task 5 test `accepts a decimal comma`.
4. **Missing Malay text** — a key added to `en.json` but not `ms.json` shows raw English/keys to BM users. → Task 2 test `ms.json has every key in en.json`.
5. **Shared phone after logout** — the service worker must never serve a cached page of user A to user B. → Task 4 test `service worker never caches pages` + manual Cache Storage check.

---

### Task 1: Baseline — latest versions, Postgres, env, user time zone

**Files:**

- Modify: `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `.env`, `.env.example`, `phpunit.xml:26-28`, `.gitignore`, `app/Models/User.php`, `database/factories/UserFactory.php`
- Create: `.env.testing`, `database/migrations/2026_12_21_000001_add_timezone_to_users_table.php`
- Test: `tests/Unit/UserTodayTest.php`

**Interfaces:**

- Produces: working `life3000` / `life3000_test` databases; all starter-kit tests green on Postgres; all packages at latest.
- Produces: `users.timezone` (string 64, default `Asia/Kuala_Lumpur`); `User::today(): Carbon\CarbonImmutable` (start of today in the user's timezone).

- [ ] **Step 0: Latest versions.** `npx npm-check-updates -u && npm install`; `composer update -W` (Composer direct deps were already latest on 2026-12-21). Then `npm run build`, `npm run check`, `npm run types:check`, `php artisan test`. If a latest major breaks the toolchain (e.g. TypeScript 7 vs `vue-tsc`), pin the newest working version and list it in the report with the error that forced it. Fix code the upgrades require (e.g. `@vueuse/core` API changes, `@laravel/passkeys` 0.4).

- [ ] **Step 1:** `createdb -h localhost -U adamemir life3000 && createdb -h localhost -U adamemir life3000_test`
- [ ] **Step 2:** `.env`: `APP_NAME=Life3000`, `APP_URL=http://life3000.test`, `DB_CONNECTION=pgsql`, `DB_HOST=localhost`, `DB_PORT=5432`, `DB_DATABASE=life3000`, `DB_USERNAME=adamemir`, `DB_PASSWORD=`. Mirror (without values for secrets) in `.env.example`.
- [ ] **Step 3:** `.env.testing` = copy of `.env` with `APP_ENV=testing`, `DB_DATABASE=life3000_test`. In `phpunit.xml` comment out the `DB_CONNECTION`/`DB_DATABASE` sqlite lines (as eps does) and keep `DB_URL` empty.
- [ ] **Step 4:** `rm -f database/database.sqlite && php artisan migrate:fresh` → Expected: all 5 starter migrations run on pgsql.
- [ ] **Step 5:** `php artisan test` → Expected: all starter tests PASS. `curl -s -o /dev/null -w '%{http_code}' http://life3000.test` → `200`.
- [ ] **Step 6:** add `.env.testing` to `.gitignore` (repo already initialised on branch `feature/m1-foundation-weight`).
- [ ] **Step 7: Time zone.** Failing test first (`tests/Unit/UserTodayTest.php`, uses Laravel TestCase):

```php
it('today follows the user timezone', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 16:30:00', 'UTC')); // 00:30 on the 21st in KL
    expect(User::factory()->make(['timezone' => 'Asia/Kuala_Lumpur'])->today()->toDateString())->toBe('2026-12-21');
    expect(User::factory()->make(['timezone' => 'UTC'])->today()->toDateString())->toBe('2026-12-20');
});
```

Then migration + `User` (`#[Fillable]`, `@property string $timezone`, `today()`), factory default `Asia/Kuala_Lumpur`.

- [ ] **Step 8:** `git add -A && git commit -m "chore: latest packages, Postgres and per-user time zone"`

---

### Task 2: Language (EN/BM) and time-zone preference

**Files:**

- Create: `database/migrations/2026_12_21_000002_add_locale_to_users_table.php`
- Create: `app/Enums/Locale.php`, `app/Http/Middleware/SetLocale.php`
- Create: `app/Http/Controllers/Settings/PreferencesController.php`, `app/Http/Requests/Settings/PreferencesUpdateRequest.php`
- Create: `resources/js/pages/settings/Preferences.vue`, `lang/en.json`, `lang/ms.json`
- Modify: `app/Models/User.php`, `app/Actions/Fortify/CreateNewUser.php`, `resources/js/pages/auth/Register.vue`, `bootstrap/app.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `routes/settings.php`, `resources/js/layouts/settings/Layout.vue`, `resources/js/app.ts`, `vite.config.ts`
- Test: `tests/Feature/Settings/PreferencesTest.php`, `tests/Unit/TranslationParityTest.php`

**Interfaces:**

- Consumes: `users.timezone`, `User::today()` (Task 1).
- Produces: `users.locale` (string 2, default `en`);
  `enum Locale: string { case En = 'en'; case Ms = 'ms'; }`;
  shared Inertia prop `locale: 'en'|'ms'`; route `preferences.edit` GET / `preferences.update` PATCH at `settings/preferences`.

- [ ] **Step 1: Write the failing tests**

```php
it('saves language and time zone', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->patch(route('preferences.update'), ['locale' => 'ms', 'timezone' => 'Asia/Kuching'])
        ->assertRedirect(route('preferences.edit'));
    expect($user->fresh())->locale->toBe('ms')->timezone->toBe('Asia/Kuching');
});

it('rejects an unknown language or time zone', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('preferences.update'), ['locale' => 'fr', 'timezone' => 'Mars/Base'])
        ->assertSessionHasErrors(['locale', 'timezone']);
});

it('serves pages in the user language', function () {
    $this->actingAs(User::factory()->create(['locale' => 'ms']))->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('locale', 'ms'));
});

it('stores the browser time zone at sign-up', function () {
    $this->post(route('register.store'), [/* starter-kit fields */ 'timezone' => 'Asia/Kuching']);
    expect(User::first()->timezone)->toBe('Asia/Kuching');
});
```

`TranslationParityTest`: `ms.json has every key in en.json` — decode both, `expect(array_diff_key($en, $ms))->toBeEmpty()` and the reverse.

- [ ] **Step 2:** `php artisan test --filter='Preferences|TranslationParity'` → FAIL (route/column missing).
- [ ] **Step 3: Implement**
    - Migration adds `locale`. `User`: add to `#[Fillable]`, `@property`.
    - `CreateNewUser`: accept optional `timezone` (`timezone:all` rule), fallback default. `Register.vue`: hidden input `timezone` = `Intl.DateTimeFormat().resolvedOptions().timeZone`.
    - `SetLocale` middleware (appended in `bootstrap/app.php` web group **before** `HandleInertiaRequests`): `App::setLocale($request->user()?->locale ?? $request->cookie('locale') ?? config('app.locale'))`. Add `'locale'` to `encryptCookies(except:)`.
    - `HandleInertiaRequests::share`: `'locale' => app()->getLocale()`.
    - Preferences page (settings layout nav item "Language & time zone"): shadcn `Select` for language (English / Bahasa Melayu) and time zone (`Intl.supportedValuesOf('timeZone')`, searchable not required).
    - `npm i laravel-vue-i18n@^2.9`; `vite.config.ts`: add `i18n()` from `laravel-vue-i18n/vite`; `app.ts` `withApp`: `app.use(i18nVue, { lang: <page locale>, resolve: async (lang) => (await import.meta.glob('../../lang/*.json')[`../../lang/${lang}.json`]()) })`; watch the shared `locale` prop and call `loadLanguageAsync` on change.
    - Translate the starter kit's visible UI strings (sidebar, settings, auth pages) into `ms.json`.
- [ ] **Step 4:** re-run filter → PASS; full `php artisan test` → PASS.
- [ ] **Step 5: Commit:** `git commit -m "feat: per-user language (EN/BM) and time zone"`

---

### Task 3: App shell — bottom tabs, navigation, confirm dialog

**Files:**

- Create: `resources/js/lib/navigation.ts`, `resources/js/components/BottomNav.vue`, `resources/js/composables/useConfirm.ts`, `resources/css/swal.css`
- Modify: `resources/js/components/AppSidebar.vue`, `resources/js/layouts/app/AppSidebarLayout.vue`, `resources/js/pages/Dashboard.vue`, `resources/css/app.css`
- Test: `tests/Feature/DashboardTest.php` (convert to Pest functions, keep both cases, add title case)

**Interfaces:**

- Produces: `export function mainNavItems(): NavItem[]` (`resources/js/lib/navigation.ts`) — single source for sidebar and bottom tabs; later tasks/milestones append entries. Starts with `Today` (`dashboard()`, icon `House`) and `Settings` (`profile.edit()`, icon `Settings`).
- Produces: `useConfirm(): { confirm(opts: { title: string; text?: string; confirmText: string; cancelText: string; danger?: boolean }): Promise<boolean> }` — SweetAlert2 with `buttonsStyling: false` and Tailwind classes matching shadcn `Button` (`danger` → destructive variant), dark mode via `html.dark` selectors in `swal.css`, focus returns to the trigger.

- [ ] **Step 1:** Test: `it('shows the Today page', …)` → `assertInertia(fn ($p) => $p->component('Dashboard'))` and the page `<Head>` title key `Today`.
- [ ] **Step 2:** `BottomNav.vue`: `md:hidden fixed inset-x-0 bottom-0` `<nav aria-label>` with links from `mainNavItems()`, `aria-current="page"` via `useCurrentUrl`, min touch target 44 px, `pb-[env(safe-area-inset-bottom)]`; content gets matching bottom padding on mobile. Sidebar uses the same list; remove starter footer links (Repository / Documentation).
- [ ] **Step 3:** `Dashboard.vue` → title/breadcrumb "Today", replace placeholder grid with an empty-state card ("Start by logging your weight") — real content arrives in Tasks 6–8.
- [ ] **Step 4:** `npm i sweetalert2@^11.26`; implement `useConfirm`.
- [ ] **Step 5:** `php artisan test`, `npm run check`, `npm run types:check` → PASS. Manual: 390 px shows bottom tabs, desktop shows sidebar only.
- [ ] **Step 6: Commit:** `git commit -m "feat: mobile shell with bottom tabs and SweetAlert confirm"`

---

### Task 4: Installable PWA

**Files:**

- Create: `public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`, `public/icons/icon-192.png`, `public/icons/icon-512.png`, `public/icons/icon-maskable-512.png`, `resources/js/lib/registerServiceWorker.ts`
- Modify: `resources/views/app.blade.php`, `resources/js/app.ts`, `public/apple-touch-icon.png`, `public/favicon.svg`
- Test: `tests/Feature/PwaTest.php`

**Interfaces:**

- Produces: manifest `{ name: "Life3000", short_name: "Life3000", start_url: "/dashboard", scope: "/", display: "standalone", theme_color, background_color, icons[192, 512, 512 maskable] }`.

- [ ] **Step 1: Failing tests**

```php
it('serves a valid manifest', function () {
    $m = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
    expect($m)->name->toBe('Life3000')->display->toBe('standalone')->start_url->toBe('/dashboard')
        ->and(collect($m['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512');
    foreach ($m['icons'] as $icon) expect(file_exists(public_path(ltrim($icon['src'], '/'))))->toBeTrue();
});

it('links the manifest from every page', function () {
    $this->get('/')->assertSee('rel="manifest"', false)->assertSee('name="theme-color"', false);
});

it('service worker never caches pages', function () {
    $sw = file_get_contents(public_path('sw.js'));
    expect($sw)->toContain("request.mode === 'navigate'")->toContain("request.headers.get('X-Inertia')")
        ->toContain("'/build/assets/'")->toContain("request.method !== 'GET'");
    // Behaviour (no HTML in Cache Storage after logout) is checked by hand in Step 4.
});
```

- [ ] **Step 2:** run → FAIL.
- [ ] **Step 3: Implement `sw.js`** (no plugin): cache name `life3000-v1`; on `fetch`, only handle `GET` same-origin. `/build/assets/*` and `/icons/*` → cache-first. Navigations (`request.mode === 'navigate'`) and any request with `X-Inertia` → network-only, falling back to cached `/offline.html` on network error. Everything else → network. `activate` deletes caches not named `life3000-v1`. Register in `app.ts` only when `import.meta.env.PROD`. Blade head: `<link rel="manifest">`, `<meta name="theme-color">` (light + dark via `media`), `apple-mobile-web-app-capable`, `apple-mobile-web-app-title`. Icons: simple Life3000 mark (SVG → PNG with `npx @vite-pwa/assets-generator` or `sips`), maskable with safe padding. `offline.html` is static, bilingual (EN + BM lines).
- [ ] **Step 4:** tests PASS. `npm run build`, then Chrome DevTools → Application: manifest has no errors, "Installable"; after login → logout, Cache Storage contains no HTML documents.
- [ ] **Step 5: Commit:** `git commit -m "feat: installable PWA with safe service worker"`

---

### Task 5: Weight module — backend

**Files:**

- Create: `app/Modules/ModuleServiceProvider.php` (register in `bootstrap/providers.php`)
- Create: `app/Modules/Weight/routes.php`, `Models/WeightEntry.php`, `Http/Controllers/WeightEntryController.php`, `Http/Requests/StoreWeightEntryRequest.php`, `Http/Requests/UpdateWeightEntryRequest.php`, `Data/WeightPoint.php`, `Enums/WeightRange.php`, `Services/WeightTrend.php`
- Create: `database/migrations/2026_12_21_000003_create_weight_entries_table.php`, `database/factories/WeightEntryFactory.php`
- Modify: `app/Models/User.php` (relation)
- Test: `tests/Feature/Weight/WeightEntryTest.php`, `tests/Unit/Weight/WeightTrendTest.php`

**Interfaces:**

- Consumes: `User::today()` (Task 1).
- Produces:
    - `ModuleServiceProvider::boot()` loads every `app/Modules/*/routes.php` inside `Route::middleware(['web', 'auth', 'verified'])`.
    - Table `weight_entries`: `id`, `user_id` FK cascade, `measured_on` date, `weight_kg` decimal(5,2), `body_fat_pct` decimal(4,1) null, `note` string(255) null, timestamps, **unique(`user_id`, `measured_on`)**.
    - `User::weightEntries(): HasMany<WeightEntry>`; `WeightEntry::user(): BelongsTo`.
    - `enum WeightRange: string { OneMonth='1m'; ThreeMonths='3m'; OneYear='1y'; All='all'; public function since(CarbonImmutable $today): ?CarbonImmutable }`.
    - `final readonly class WeightPoint { public function __construct(public string $date, public float $weightKg, public float $average7d) {} }`.
    - `WeightTrend::series(Collection<int, WeightEntry> $entries): list<WeightPoint>` — sorted by date; `average7d` = mean of entries whose date is within the 7 calendar days ending on that date (inclusive), rounded to 2 dp.
    - Routes (`weight.` prefix, path `weight`): `index` GET, `store` POST, `update` PUT `{entry}`, `destroy` DELETE `{entry}`. `index` renders `weight/Index` with props `entries` (newest first, paginated 30), `series` (list<WeightPoint>), `range`, `latest` (`{date, weight_kg}|null`), `change` (float|null: latest − first in range), `today` (user's today, `Y-m-d`).

- [ ] **Step 1: Failing tests** (Feature)

```php
it('logs a weight', fn () => /* post weight.store {measured_on: today, weight_kg: 72.4} → redirect, 1 row, 72.40 */);
it('saving twice for the same day keeps one entry', fn () => /* two posts same date 72.4 then 72.1 → count 1, weight 72.10 */);
it('accepts a decimal comma', fn () => /* weight_kg "72,5" → stored 72.50 */);
it('accepts today in the user timezone', fn () => /* travelTo 2026-12-20 16:30 UTC, user Asia/Kuala_Lumpur, measured_on 2026-12-21 → ok */);
it('rejects future dates and impossible weights', fn () => /* measured_on tomorrow (user tz), weight 10 and 500 → errors measured_on, weight_kg */);
it('cannot touch another user entry', fn () => /* update and destroy someone else's id → 404, row unchanged */);
it('shows the chart series for the chosen range', fn () => /* travelTo 2026-12-21 08:00 KL; entries 2026-09-01..2026-12-21, range=1m → series dates all >= 2026-11-21 */);
it('shows an empty page with no entries', fn () => /* series [], latest null, change null, 200 */);
```

Unit `WeightTrendTest`: entries 12-01=80, 12-03=79, 12-10=78 → averages 80.00, 79.50, 78.00 (12-10 window 12-04..12-10 holds only itself); single entry → average equals weight; unsorted input → sorted output.

- [ ] **Step 2:** `php artisan test --filter=Weight` → FAIL.
- [ ] **Step 3: Implement.** Requests: `measured_on` `required|date|before_or_equal:` + `$this->user()->today()->toDateString()`; `weight_kg` `required|numeric|between:20,400` after `prepareForValidation` replaces `,` with `.`; `body_fat_pct` `nullable|numeric|between:2,75`; `note` `nullable|string|max:255`. `store` uses `updateOrCreate(['measured_on' => …], [...])` on the user's relation (idempotent with the unique index). Controller success → `back()` with flash toast (translated). PHPDoc on each action lists 404 (not owner) and 422 (validation).
- [ ] **Step 4:** run → PASS; `composer types:check` → no errors.
- [ ] **Step 5: Commit:** `git commit -m "feat: weight entries with 7-day trend"`

---

### Task 6: Weight module — page and chart

**Files:**

- Create: `resources/js/pages/weight/Index.vue`, `resources/js/components/weight/WeightChart.vue`, `resources/js/components/weight/WeightEntryForm.vue`, `resources/js/components/weight/WeightHistory.vue`, `resources/js/types/weight.ts`
- Modify: `resources/js/lib/navigation.ts` (add `Weight`, icon `Scale`, after Today), `lang/en.json`, `lang/ms.json`

**Interfaces:**

- Consumes: Task 5 props plus `goalKg: number|null` (added to `weight.index` by Task 7) and Wayfinder actions `@/actions/App/Modules/Weight/Http/Controllers/WeightEntryController`; `useConfirm()` (Task 3).
- Produces: `WeightChart` props `{ series: WeightPoint[]; goalKg?: number | null }` — dashed goal line when `goalKg` is set.

- [ ] **Step 1:** `npm i vue-chartjs@^5.3 chart.js@^4.6`.
- [ ] **Step 2:** Page layout (mobile first): quick-entry card on top (date defaults to `today` prop, `inputmode="decimal"` weight field, optional body-fat + note behind "More"), range tabs `1M / 3M / 1Y / All` (Inertia visit with `?range=`, `preserveScroll`), chart, then history list with edit (inline form in a `Sheet`) and delete (`useConfirm` with `danger`). Latest weight + change (green when moving toward the goal is out of scope here — neutral colour).
- [ ] **Step 3:** `WeightChart`: two lines — daily weight (points) and 7-day average (thicker, no points); colours from CSS variables so dark mode works; `aria-label` summary text ("Weight from {start} to {end}: {first} kg to {last} kg") plus a visually hidden table of the points for screen readers. Empty series → empty-state message, no canvas.
- [ ] **Step 4:** `npm run check && npm run types:check` → PASS. Manual at 390 px + desktop, light + dark, EN + BM: add, re-add same day (one row), edit, delete with confirm, switch ranges.
- [ ] **Step 5: Commit:** `git commit -m "feat: weight page with trend chart"`

---

### Task 7: Body profile and daily targets

**Files:**

- Create: `app/Modules/Profile/routes.php`, `Models/Profile.php`, `Enums/{Sex,ActivityLevel,Goal}.php`, `Data/BodyStats.php`, `Data/DailyTargets.php`, `Services/TargetCalculator.php`, `Http/Controllers/BodyProfileController.php`, `Http/Requests/UpdateBodyProfileRequest.php`
- Create: `database/migrations/2026_12_21_000004_create_profiles_table.php`, `database/factories/ProfileFactory.php`
- Create: `resources/js/pages/settings/Body.vue`
- Modify: `app/Models/User.php`, `resources/js/layouts/settings/Layout.vue`, `WeightEntryController::index` (prop `goalKg`)
- Test: `tests/Unit/Profile/TargetCalculatorTest.php`, `tests/Feature/Profile/BodyProfileTest.php`

**Interfaces:**

- Consumes: `User::weightEntries()`, `User::today()`.
- Produces:
    - Table `profiles`: `user_id` unique FK cascade, `height_cm` smallint, `sex` string, `birth_date` date, `activity_level` string, `goal` string, `goal_weight_kg` decimal(5,2) null, `target_kcal` int, `target_protein_g` int, `target_carbs_g` int, `target_fat_g` int, timestamps.
    - `User::profile(): HasOne<Profile>`.
    - Enums: `Sex {Male='male', Female='female'}`, `ActivityLevel: string {Sedentary='sedentary', Light='light', Moderate='moderate', Active='active', VeryActive='very_active'}` with `multiplier(): float` (1.2 / 1.375 / 1.55 / 1.725 / 1.9), `Goal {Lose='lose', Maintain='maintain', Gain='gain'}` with `kcalAdjustment(): int` (−500 / 0 / +300).
    - `final readonly class BodyStats { Sex $sex; int $heightCm; int $ageYears; float $weightKg; ActivityLevel $activity; Goal $goal; }`
    - `final readonly class DailyTargets { int $kcal; int $proteinG; int $carbsG; int $fatG; }`
    - `TargetCalculator::calculate(BodyStats $s): DailyTargets`
    - Routes: `profile.body.edit` GET / `profile.body.update` PUT at `settings/body`.

- [ ] **Step 1: Failing unit tests** — values pinned by the spec's Mifflin-St Jeor rule:

```php
it('calculates maintenance for an active man', function () {
    $t = (new TargetCalculator)->calculate(new BodyStats(Sex::Male, 175, 30, 80.0, ActivityLevel::Moderate, Goal::Maintain));
    expect([$t->kcal, $t->proteinG, $t->fatG, $t->carbsG])->toBe([2710, 144, 75, 365]);
});

it('never goes below the floor when losing', function () {
    $t = (new TargetCalculator)->calculate(new BodyStats(Sex::Female, 165, 25, 60.0, ActivityLevel::Light, Goal::Lose));
    expect([$t->kcal, $t->proteinG, $t->fatG, $t->carbsG])->toBe([1350, 108, 38, 144]);
});
```

- [ ] **Step 2: Implement `calculate`:**

```
bmr   = 10·kg + 6.25·cm − 5·age + (male ? 5 : −161)
kcal  = round_to_10( max(bmr·activity.multiplier + goal.kcalAdjustment, male ? 1500 : 1200) )
protein_g = round(1.8 · kg)
fat_g     = round(kcal · 0.25 / 9)
carbs_g   = max(0, round((kcal − protein_g·4 − fat_g·9) / 4))
```

(PHP `round()` half-up; floor applies after the goal adjustment.)

- [ ] **Step 3: Failing feature tests** (`BodyProfileTest`):
    - `it('fills targets when left empty')` — PUT body stats + `current_weight_kg` 80, targets null → stored targets equal `TargetCalculator` result, and a weight entry for the user's today exists.
    - `it('keeps targets the user typed')` — explicit `target_kcal` 2000 etc. → stored as given.
    - `it('uses the latest weight when none is typed')` — existing entry 81.0, no `current_weight_kg` → targets from 81.0.
    - `it('needs a weight to calculate')` — no entries, no `current_weight_kg`, targets null → 422 on `current_weight_kg`.
    - `it('validates body stats')` — height 90 / 260, birth date making age < 13, goal weight 10 → errors.
    - `it('passes the goal weight to the weight chart')` — `weight.index` has prop `goalKg` = profile value.
- [ ] **Step 4: Implement** controller (`updateOrCreate` on `user()->profile()`; when any target field is null, all four are recalculated), request (`height_cm` 100–250, `birth_date` before user's today minus 13 years and after 1900-01-01, `current_weight_kg` nullable 20–400 with comma handling as Task 5, targets nullable ints: kcal 800–6000, grams 0–600), `Body.vue` under settings with a "Recalculate" button that clears the four target fields and submits. (The chart's goal line is drawn in Task 6, which runs after this task.)
- [ ] **Step 5:** `php artisan test --filter='Profile|TargetCalculator|Weight'` → PASS.
- [ ] **Step 6: Commit:** `git commit -m "feat: body profile with calculated daily targets"`

---

### Task 8: Today page, docs, full check

**Files:**

- Create: `app/Http/Controllers/TodayController.php`, `docs/features/weight.md`, `docs/features/profile-targets.md`
- Modify: `routes/web.php` (`dashboard` route → `TodayController`, name unchanged), `resources/js/pages/Dashboard.vue`, `README.md`
- Test: `tests/Feature/DashboardTest.php`

**Interfaces:**

- Consumes: `User::profile()`, `User::weightEntries()`, `User::today()`.
- Produces: `Dashboard` props `targets: DailyTargets|null`, `latestWeight: {date, weight_kg}|null`, `weightChange7d: float|null`.

- [ ] **Step 1: Failing tests:** new user → `targets` null and `latestWeight` null (page shows "Set up your targets" card linking `profile.body.edit`); user with profile + entries 80.0 on 12-14 and 79.2 on 12-21 → `weightChange7d` −0.8 (rule: latest − the newest entry dated ≤ latest date − 7 days; null if none); another user's data never appears.
- [ ] **Step 2:** Implement controller and page: targets card (kcal + P/C/F — consumed values come in M4), latest weight card with 7-day change and link to Weight, quick "Log weight" button.
- [ ] **Step 3:** README: what Life3000 is, stack, setup (`createdb`, `.env`, `composer setup`), test commands, module layout, Supabase note. Feature docs per module.
- [ ] **Step 4: Full verification:** `composer lint:check && composer types:check && php artisan test && npm run check && npm run types:check && npm run build` → all PASS. One headed Playwright session (`--workers=1`) at 390 px and 1280 px, light + dark, EN + BM: register → verify (log mailer) → set body profile → log weight twice same day → see chart + goal line → Today shows targets and weight → install prompt available in Chrome. `browser_close` after.
- [ ] **Step 5: Commit:** `git commit -m "feat: Today summary and docs"`

---

## Execution order (parallel waves)

A: Task 1 → B: Tasks 2 ∥ 4 ∥ 5 → C: Tasks 3 ∥ 7 → D: Task 6 → E: Task 8. Each wave's branches are merged into
`feature/m1-foundation-weight` before the next wave starts.

## Next plans (not in this one)

M3 Vehicles · M4 Nutrition (manual) · M5 LLM layer + AI logging · M6 Reminders (web push) · M7 Insights + chat — one plan each, written when the previous milestone is done.
