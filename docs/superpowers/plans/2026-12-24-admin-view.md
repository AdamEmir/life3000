# Admin view Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An owner-only Admin area at `/admin` with AI usage, AI settings, Users and App health pages.

**Architecture:** A new module `app/Modules/Admin` (routes.php, controllers, services, DTOs, its own service provider)
renders Inertia pages under `resources/js/pages/admin/` inside a shared admin layout. Access is a `users.is_admin` flag
behind a gate that answers 404. AI settings live in an `app_settings` table, and an `AiSettings` service writes the
overrides into `config('llm.*')` at boot and before each queued job, so the existing AI code reads the values in effect.

**Tech Stack:** Laravel 13, PHP 8.5, PostgreSQL, Pest v4, Inertia 3 (SSR), Vue 3.5 + TypeScript, Tailwind 4,
shadcn-vue, Chart.js via vue-chartjs, SweetAlert2 via `resources/js/composables/useConfirm.ts`, Wayfinder.

**Spec:** `docs/superpowers/specs/2026-12-24-admin-view-design.md`

## Global Constraints

- Everyone except an admin who is not disabled gets **404** on every `/admin` URL, never 403.
- The admin pages show counts, times and account facts only. No meal or food names, AI input text, AI answers,
  photos, weights, cars, chats, push endpoints or keys.
- `OLLAMA_*` values, VAPID keys and push endpoints never appear in code, tests, logs, page props or command output.
- The AI connection (`llm.base_url`, `llm.username`, `llm.password`) is never editable or shown on screen.
- These need a recent password confirmation (`Illuminate\Auth\Middleware\RequirePassword`, as in `routes/settings.php`):
  saving or clearing a setting, disabling or enabling a user, and retrying or deleting a failed job.
- Commit messages are `<type>: <short description>` with no `Co-Authored-By` or AI attribution line.
- PHPDoc on every public method, Model and DTO. Page props are `final readonly` DTO classes in
  `app/Modules/Admin/Data`.
- Pest feature tests go in `tests/Feature/Admin/`. Run a file with `php artisan test --compact <path>`.
- Every new UI string goes into both `lang/en.json` and `lang/ms.json` (Malay translation), because the
  translation parity test requires both.
- Accessibility (WCAG 2.2 AA):
    - tables have `<th scope="col">`;
    - every control has a visible label or an `aria-label`;
    - focus is visible and targets are at least 44 px (`h-11`);
    - confirms use `useConfirm` (SweetAlert2), never `confirm()`.
- Before every commit, run Pint (`vendor/bin/pint --dirty`), `npx vp check --fix` and `npm run types:check`.
  Node needs this PATH prefix:
  `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v26.13.1/bin:$PATH"`.
- Wayfinder actions are regenerated with `php artisan wayfinder:generate --with-form` after adding routes.
- Use the names fixed in each task's Interfaces block exactly.

## Review Focus

1. A setting saved with the same value as `.env` still shows **Set here**, and **Use .env value** makes it read
   **From .env** again → Task 3 test `it shows where each value comes from`.
2. An admin who is disabled while logged in loses `/admin` on the next request (404 after logout) → Task 2 test
   `it logs a disabled user out on the next request`.
3. AI usage with no calls in the period renders zeros and an empty table, with no division by zero → Task 5 test
   `it shows zeros when there were no calls`.
4. A user search containing `%` or `_` matches literally → Task 6 test `it searches literally`.
5. A long-running worker picks up a saved model on its next job → Task 3 test
   `it applies saved settings before each queued job`.

---

### Task 1: Admin access, module and layout

**Files:**

- Create: `database/migrations/2026_12_24_000001_add_admin_columns_to_users_table.php` (`is_admin` boolean default
  false, `disabled_at` timestampTz nullable, `last_seen_at` timestampTz nullable)
- Modify: `app/Models/User.php` (casts: `is_admin` bool, `disabled_at` and `last_seen_at` immutable_datetime;
  `@property` docs; NOT fillable). Add `isActiveAdmin(): bool`.
- Modify: `database/factories/UserFactory.php`: add states `admin()` and `disabled()`.
- Create: `app/Modules/Admin/AdminServiceProvider.php` (register `Gate::define('admin', fn (User $u) => $u->isActiveAdmin())`;
  register the commands) and add it to `bootstrap/providers.php`.
- Create: `app/Modules/Admin/Console/AdminGrantCommand.php` (`admin:grant {email}`),
  `app/Modules/Admin/Console/AdminRevokeCommand.php` (`admin:revoke {email}`).
- Create: `app/Modules/Admin/Http/Middleware/EnsureAdmin.php` (aborts 404 unless the gate allows).
- Create: `app/Modules/Admin/routes.php`:
  `Route::middleware(['web','auth','verified', EnsureAdmin::class])->prefix('admin')->name('admin.')`. Inside it,
  `GET /admin` redirects to `/admin/ai` (named `admin.index`).
- Modify: `app/Data/AuthUser.php`: add `bool $isAdmin` (true only for an active admin).
- Modify: `resources/js/types/auth.ts`: add `isAdmin: boolean`.
- Create: `resources/js/layouts/admin/Layout.vue`: the same shape as `resources/js/layouts/settings/Layout.vue`, with
  a nav of AI usage (`/admin/ai`), AI settings (`/admin/ai/settings`), Users (`/admin/users`) and App health
  (`/admin/health`). Build the hrefs as plain strings for now; later tasks swap in Wayfinder actions.
- Modify: `resources/js/components/AppSidebar.vue`: an **Admin** item (lucide `ShieldCheck`, href `/admin`) shown only
  when `page.props.auth.user.isAdmin`.
- Modify: `resources/js/components/UserMenuContent.vue`: the same **Admin** link for admins, so it is reachable on phones
  (the bottom tabs stay at five).
- Test: `tests/Feature/Admin/AdminAccessTest.php`

**Interfaces:**

- Produces:
    - `User::isActiveAdmin(): bool` (is_admin and disabled_at null);
    - `UserFactory::admin()` and `UserFactory::disabled()`;
    - gate `admin`;
    - middleware `App\Modules\Admin\Http\Middleware\EnsureAdmin`;
    - the route group above (later tasks add routes inside it);
    - `AuthUser->isAdmin`;
    - the Vue layout `@/layouts/admin/Layout.vue`, which wraps a page through `defineOptions({ layout: [AppLayout, AdminLayout] })`
      in the same way the settings pages use their layout.

- [ ] **Step 1: Write the failing tests** in `AdminAccessTest.php`:
    - `it answers 404 to a guest, a user and a disabled admin`: a guest gets a redirect to login. A plain user, and an
      admin made `->admin()->disabled()`, each `->get('/admin')->assertNotFound()`.
    - `it lets an admin in`: `actingAs(User::factory()->admin()->create())->get('/admin')->assertRedirect('/admin/ai')`.
    - `it grants and revokes admin from the command line`:
        - `artisan('admin:grant', ['email' => $u->email])->assertSuccessful()` makes `is_admin` true.
        - `admin:grant` with an unknown email ends with `assertFailed()`.
        - `admin:revoke` on the only admin ends with `assertFailed()`, and the user stays admin.
        - With two admins, `admin:revoke` succeeds.
    - `it never mass-assigns the admin flag`: `User::factory()->create()->fill(['is_admin' => true])` leaves `is_admin`
      false.
    - `it shares isAdmin only with an active admin`: `get('/dashboard')` gives `auth.user.isAdmin` false for a user and
      true for an admin.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Admin/AdminAccessTest.php`. Expected: FAIL (no route
      or column).
- [ ] **Step 3: Implement** the files above. The commands print only the email and the result, never other user data.
      Run `php artisan migrate`.
- [ ] **Step 4: Run** the test file. Expected: PASS. Then run `php artisan test --compact`. Expected: all pass.
- [ ] **Step 5: Commit** `feat: admin flag, admin:grant and admin:revoke, and the hidden /admin area`

### Task 2: Disabled accounts and last seen

**Files:**

- Create: `app/Modules/Admin/Http/Middleware/BlockDisabledUser.php`. When the authenticated user has `disabled_at`, it
  logs them out (`Auth::guard('web')->logout()`, invalidates the session and regenerates the token), then redirects to
  `route('login')` with `status` = "This account is disabled.".
- Create: `app/Modules/Admin/Http/Middleware/TouchLastSeen.php`. It sets `last_seen_at = now()` with `saveQuietly()`
  (no `updated_at` change) when the value is null or older than 5 minutes.
- Modify: `bootstrap/app.php`. Append both middleware to the `web` group, after `HandleInertiaRequests`:
  `BlockDisabledUser` first, then `TouchLastSeen`.
- Modify: `app/Providers/FortifyServiceProvider.php`. Add `Fortify::authenticateUsing`, which returns the user when the
  password matches and they are not disabled. For a disabled user it throws
  `ValidationException::withMessages([Fortify::username() => __('This account is disabled.')])`. Two-factor, passkeys
  and remember-me are covered by the middleware.
- Create: `app/Modules/Admin/Services/AccountStatus.php`:
    - `disable(User $user): void` sets `disabled_at`, deletes the user's `sessions` rows and nulls `remember_token`.
    - `enable(User $user): void` clears `disabled_at`.
- Test: `tests/Feature/Admin/DisabledAccountTest.php`

**Interfaces:**

- Consumes: `UserFactory::disabled()` and `admin()` (Task 1).
- Produces: `App\Modules\Admin\Services\AccountStatus::disable(User): void` and `::enable(User): void` (used by Task 6).

- [ ] **Step 1: Write the failing tests:**
    - `it refuses the login of a disabled account`: post `/login` with the right password. The response has session
      errors on `email` and the user is not authenticated (`assertGuest()`).
    - `it logs a disabled user out on the next request`: `actingAs($admin)`, then set `disabled_at`.
      `get('/dashboard')` redirects to `/login` and the user is a guest. `get('/admin')` then redirects to login.
    - `it ends every session and remembered login when disabled`: insert 2 `sessions` rows for the user and set a
      `remember_token`. After `AccountStatus::disable`, the sessions count is 0, `remember_token` is null and
      `disabled_at` is not null.
    - `it lets an enabled account log in again`.
    - `it records when a user was last seen, at most every 5 minutes`:
        - `travelTo('2026-12-24 10:00')`; `get('/dashboard')` sets `last_seen_at` to 10:00.
        - At 10:03, another request leaves it at 10:00.
        - At 10:06, it moves to 10:06.
        - `updated_at` is unchanged.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Admin/DisabledAccountTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.** Add "This account is disabled." to both lang files (ms: "Akaun ini telah dinyahaktifkan.").
- [ ] **Step 4: Run** the file and then the full suite. Expected: PASS (the existing auth tests stay green).
- [ ] **Step 5: Commit** `feat: disabled accounts cannot log in and are logged out, and last seen is recorded`

### Task 3: AI settings service (overrides on top of .env)

**Files:**

- Create: `database/migrations/2026_12_24_000002_create_app_settings_table.php`:
    - `key` string(100) primary;
    - `value` jsonb;
    - `updated_by` foreignId nullable to users, nullOnDelete;
    - timestamps.
- Create: `app/Modules/Admin/Models/AppSetting.php`.
- Create: `app/Modules/Admin/Settings/AiSettings.php`.
- Create: `app/Modules/Admin/Data/AiSettingData.php` (`key`, `value`, `source` 'here'|'env', `envValue`).
- Modify: `app/Modules/Admin/AdminServiceProvider.php`. In `boot()`, call `AiSettings::apply()`, guarded by
  `Schema::hasTable('app_settings')` and cached. Add `Queue::before(fn () => app(AiSettings::class)->apply())`.
- Modify: `app/Modules/Llm/Jobs/RunLlmDraft.php`. Replace the constructor-computed `$timeout` with a fixed
  `public int $timeout = 170;` (the 150 s maximum plus 20 s, below the queue's 180 s `retry_after`). Update its
  docblock.
- Test: `tests/Feature/Admin/AiSettingsTest.php`

**Interfaces:**

- Produces, on `App\Modules\Admin\Settings\AiSettings`:
    - `public const array KEYS`. Each key maps to its `config('llm.…')` path and its validation rules:
        - `enabled` → `llm.driver`. Boolean; false sets the driver to null.
        - `reasoning_effort` → `llm.reasoning_effort`. Null or one of `LlmOptions::REASONING_EFFORTS`.
        - `models.meal_text`, `models.meal_photo`, `models.service_receipt`, `models.weekly_insight`, `models.chat`.
          String 1–100.
        - `limits.meal_text`, `limits.meal_photo`, `limits.service_receipt`, `limits.weekly_insight`, `limits.chat`.
          Integer 0–1000.
        - `timeout_ms`. Integer 10000–150000.
        - `max_tokens`. Integer 4000–32000.
        - `temperature`. Number 0–1.
    - `apply(): void`. Writes every stored override into config, on top of the `.env` values. It keeps the original
      values from its first call, so a later save or clear can restore them. It then calls
      `app()->forgetInstance(LlmClient::class)`.
    - `set(string $key, mixed $value, User $by): void`. Stores the value, clears the cache, applies and logs
      `Log::info('AI setting changed', ['key' => $key, 'by' => $by->id])`. The value itself is never logged.
    - `clear(string $key, User $by): void`. Removes the override.
    - `all(): list<AiSettingData>`. The value in effect, its source and the `.env` value, for every key.
- Effect of `enabled`: true keeps the `.env`-resolved driver; false sets `llm.driver` to null.

- [ ] **Step 1: Write the failing tests:**
    - `it overrides the thinking level and the model from the database`: `set('reasoning_effort','low')` gives
      `LlmOptions::forTask(LlmTask::MealText)->reasoningEffort === 'low'`. `set('models.meal_photo','x-vision')` gives
      `LlmTask::MealPhoto->model() === 'x-vision'`.
    - `it turns the AI off and on`: `set('enabled', false)` makes `app(LlmDrafts::class)->available()` false. `clear`
      makes it true again (with `config(['llm.driver' => 'fake'])` as the `.env` value).
    - `it blocks a task with a limit of 0`: `set('limits.meal_text', 0)`; `LlmLimiter::hit` throws `LlmRateLimited` on
      the first call.
    - `it shows where each value comes from`: before a save, `source` is `env`. After `set` with the same value as
      `.env` it is `here`. After `clear` it is `env` again.
    - `it applies saved settings before each queued job`:
        - `set('models.meal_text','m2')` happens directly in the DB, simulating another process.
        - Then `Queue::before`'s callbacks are fired by dispatching a sync job (or by calling the registered callback).
        - Then `LlmTask::MealText->model() === 'm2'`, and `app(LlmClient::class)` is a fresh instance.
    - `it never stores or shows the connection`: `KEYS` has no `base_url`, `username` or `password`, and
      `all()` output, JSON-encoded, does not contain `config('llm.password')`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Admin/AiSettingsTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement.**
    - Cache the rows under `admin:app_settings` with `Cache::rememberForever`, and forget the key on set and clear.
    - Validate in the service with `Validator::make` against `KEYS`; a bad value throws `ValidationException`.
- [ ] **Step 4: Run** the file and then the full suite. Expected: PASS.
- [ ] **Step 5: Commit** `feat: AI settings stored in the database override .env, applied before each job`

### Task 4: AI settings page

**Files:**

- Create: `app/Modules/Admin/Http/Controllers/AiSettingsController.php`:
    - `edit()` renders `admin/AiSettings` with prop `settings` = `AiSettings::all()` and prop `efforts` =
      `LlmOptions::REASONING_EFFORTS`.
    - `update(UpdateAiSettingRequest)` handles `PUT /admin/ai/settings`, body `{ key, value }`, then redirects back.
    - `destroy(string $key)` handles `DELETE /admin/ai/settings/{key}`, where `key` must be in `KEYS` (else 404), then
      redirects back.
    - Both write routes carry `RequirePassword::class`.
- Create: `app/Modules/Admin/Http/Requests/UpdateAiSettingRequest.php` (`key` in `KEYS`; `value` per the key's rules).
- Create: `resources/js/pages/admin/AiSettings.vue`:
    - Groups: **General** (AI on, Thinking level, Timeout, Reply token limit, Temperature), **Model per task** and
      **Hourly limit per task** (the insight limit labelled "per day").
    - Each row shows a label, the control, a source badge ("Set here" / "From .env: <value>"), a **Save** button and a
      **Use .env value** button (shown only when the source is `here`).
    - Field errors use `InputError`. AI on is a checkbox. Thinking level is a native `<select>` with "Model default"
      plus the four levels.
- Modify: the `admin/Layout.vue` link for AI settings to use the Wayfinder action.
- Test: `tests/Feature/Admin/AiSettingsPageTest.php`

**Interfaces:**

- Consumes: `AiSettings`, `AiSettingData` (Task 3).
- Produces: routes `admin.ai.settings.edit`, `admin.ai.settings.update` and `admin.ai.settings.destroy`.

- [ ] **Step 1: Write the failing tests:**
    - `it shows every setting with its source`: the Inertia component is `admin/AiSettings` and `settings` has as many
      entries as `KEYS`.
    - `it saves a setting after the password was confirmed`: with `session(['auth.password_confirmed_at' => time()])`,
      `put` `{key:'reasoning_effort', value:'medium'}` redirects, and `config('llm.reasoning_effort')` is `'medium'`.
    - `it asks for the password first`: without the confirmation it redirects to `password.confirm`.
    - `it refuses a value out of range`:
        - `timeout_ms` 200000 gives session errors on `value`.
        - Key `password` gives errors on `key`.
        - DELETE `/admin/ai/settings/password` is a 404.
    - `it answers 404 to a non-admin` for GET, PUT and DELETE.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement** the controller, request, routes, Wayfinder regeneration, page and lang keys (en + ms).
- [ ] **Step 4: Run** the file and the full suite, plus `npm run types:check`. Expected: PASS.
- [ ] **Step 5: Commit** `feat: admin AI settings page`

### Task 5: AI usage page

**Files:**

- Create: `app/Modules/Admin/Services/AiUsage.php`, with
  `forPeriod(string $period, CarbonImmutable $now): AiUsageData`. `$period` is one of `24h`, `7d`, `30d`; anything
  else means `7d`.
- Create: `app/Modules/Admin/Data/AiUsageData.php`, `AiTaskUsageData.php` and `AiCallData.php`.
- Create: `app/Modules/Admin/Http/Controllers/AiUsageController.php`. Its `index(Request)` handles `GET /admin/ai`
  (`?period=`) and renders `admin/AiUsage` with props `period` and `usage`.
- Modify: `app/Modules/Llm/Models/LlmRequest.php`. Use `Prunable`: rows with `created_at` older than 90 days.
- Modify: `routes/console.php`. Add `LlmRequest::class` to the `model:prune` list and update the comment.
- Create: `resources/js/pages/admin/AiUsage.vue`:
    - a period switch (three links, `aria-current` on the active one);
    - the per-task table;
    - "Over 60 s: N calls";
    - a stacked bar chart of ok and failed per day (vue-chartjs, colours from the CSS tokens as in
      `WeightChart.vue`);
    - the last-50 table.
- Add the shadcn-vue table component: `npx shadcn-vue@latest add table`. If the CLI cannot run, write
  `resources/js/components/ui/table/*` by hand, with the same API.
- Test: `tests/Feature/Admin/AiUsageTest.php`

**Interfaces:**

- `AiUsageData`:
    - `period: string`;
    - `tasks: list<AiTaskUsageData>`;
    - `perDay: list<array{date: string, ok: int, failed: int}>`;
    - `overLimit: int` (calls with ms > 60000);
    - `recent: list<AiCallData>`.
- `AiTaskUsageData`:
    - `task` (the `llm_requests.task` value) and `label`, one of: Meal (typed) for meal_text, Meal (photo) for
      meal_photo, Fix with AI for refine_meal, Receipt for service_receipt, Weekly insight for weekly_insight, Chat
      for chat;
    - `calls`, `ok`;
    - `failures: array<string,int>`;
    - `medianMs: ?int`, `p90Ms: ?int` (Postgres `percentile_cont`), `avgTokensOut: ?int`.
- `AiCallData`: `at` (ISO 8601), `task`, `model`, `ms`, `tokensIn`, `tokensOut`, `status`, `userId`.

- [ ] **Step 1: Write the failing tests.** Seed `llm_requests` rows directly.
    - `it summarises each task over the period`:
        - Insert 3 meal_text rows (ok 10000 ms, ok 30000 ms, invalid_json 70000 ms) and 1 chat row from 10 days ago.
        - With period `7d`, meal_text has calls 3, ok 2, failures `['invalid_json' => 1]` and medianMs 30000.
        - `overLimit` is 1. Chat is absent, or has calls 0.
    - `it shows zeros when there were no calls`: every task has calls 0, `recent` is empty and the response is 200.
    - `it lists the last 50 calls without any user content`: insert 60 rows; `recent` has 50, newest first. The JSON
      of the page props contains none of the strings in any `llm_drafts.input_text` seeded with marker text
      "SECRET-MEAL".
    - `it prunes calls older than 90 days`: `artisan('model:prune', ['--model' => [LlmRequest::class]])` removes a
      91-day-old row and keeps an 89-day-old one.
    - `it answers 404 to a non-admin`.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement**, with lang keys in en + ms.
- [ ] **Step 4: Run** the file, the full suite and the JS checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: admin AI usage page and pruning of AI call logs after 90 days`

### Task 6: Users page

**Files:**

- Create: `app/Modules/Admin/Http/Controllers/UserController.php`:
    - `index(Request)` handles `GET /admin/users?search=&page=`, 25 a page, newest first.
    - `disable(User $user)` handles `POST /admin/users/{user}/disable`.
    - `enable(User $user)` handles `POST /admin/users/{user}/enable`.
    - The two write routes carry `RequirePassword`.
- Create: `app/Modules/Admin/Data/AdminUserData.php`:
    - `id`, `name`, `email`;
    - `joinedAt`, `lastSeenAt: ?string`;
    - `verified: bool`, `twoFactor: bool`, `isAdmin: bool`, `disabled: bool`;
    - `meals: int`, `aiCalls30d: int`.
    - Build the counts with `withCount`; there must be no N+1 queries.
- Create: `resources/js/pages/admin/Users.vue`:
    - a search box (debounced 300 ms, `router.get` with `preserveState`);
    - a table with the columns above;
    - pagination links;
    - per row, **Disable** or **Enable**, each with a `useConfirm` dialog ("Disable <name>? They are logged out and
      can't log in until enabled.").
    - Admin rows and your own row have no Disable button.
- Test: `tests/Feature/Admin/UsersTest.php`

**Interfaces:**

- Consumes: `AccountStatus` (Task 2).
- Produces: routes `admin.users.index`, `admin.users.disable` and `admin.users.enable`.

- [ ] **Step 1: Write the failing tests:**
    - `it lists users newest first with their counts`: a user with 2 meals and 3 llm_requests in the last 30 days
      (plus 1 older) has `meals` 2 and `aiCalls30d` 3.
    - `it searches literally`:
        - Users "50% Ali" and "Abu".
        - `search=50%` returns only "50% Ali".
        - `search=_` returns none, unless a name contains `_`.
        - Escape `%`, `_` and `\` and use `ilike`.
    - `it pages 25 at a time`.
    - `it disables and enables a user after the password was confirmed`.
    - `it refuses to disable yourself or another admin`: both give a 422 with session errors on `user`, and nothing
      changes.
    - `it never shows a user's content`: the page props JSON lacks a seeded meal item name, "SECRET-FOOD".
    - `it answers 404 to a non-admin` for all three routes.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement**, with lang keys in en + ms.
- [ ] **Step 4: Run** the file, the full suite and the JS checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: admin users page with disable and enable`

### Task 7: App health page

**Files:**

- Create: `database/migrations/2026_12_24_000003_create_push_failures_table.php`: `id`, `host` string(255) nullable,
  `status` smallint nullable, `expired` boolean, `reason` string(200), `created_at`.
- Create: `app/Modules/Reminders/Models/PushFailure.php`. Prunable after 30 days; added to the `model:prune` list in
  `routes/console.php`.
- Modify: `app/Modules/Reminders/Listeners/LogPushFailure.php`. It also creates a `PushFailure` with the same four
  values it logs; it stores no endpoint and no keys.
- Modify: `routes/console.php`. Each of `reminders:dispatch`, `insights:generate` and `model:prune` gets
  `->onSuccess(fn () => Cache::forever("admin:schedule:<command>", now()->toIso8601String()))`.
- Create: `app/Modules/Admin/Services/AppHealth.php`, with `snapshot(CarbonImmutable $now): AppHealthData`.
- Create: `app/Modules/Admin/Data/AppHealthData.php`:
    - `queueWaiting: int`, `oldestWaitingSeconds: ?int`;
    - `failedJobs: int`, `failed: list<FailedJobData>`, where each entry has `uuid`, `job` (the payload's
      `displayName`), `queue`, `failedAt`, and `error` (the exception's first line, cut to 200 characters);
    - `pushFailures24h: int`, `pushFailures7d: int`, `pushRecent: list<…>` (the last 20);
    - `schedule: list<array{command: string, lastRunAt: ?string, late: bool}>`. `late` means the last run is older
      than twice the interval: dispatch 15 min, insights 60 min, prune 1440 min.
- Create: `app/Modules/Admin/Http/Controllers/HealthController.php`:
    - `index` handles `GET /admin/health`;
    - `retry(string $uuid)` handles `POST /admin/health/failed/{uuid}/retry` via `Artisan::call('queue:retry', ['id' => [$uuid]])`;
    - `forget(string $uuid)` handles `DELETE /admin/health/failed/{uuid}` via `queue:forget`;
    - both write routes carry `RequirePassword`; an unknown uuid is a 404.
- Create: `resources/js/pages/admin/Health.vue`: four cards (Queue, Failed jobs with Retry / Delete and a confirm for
  Delete, Push failures, Scheduler with a "Late" badge).
- Test: `tests/Feature/Admin/HealthTest.php`

**Interfaces:**

- Produces: routes `admin.health.index`, `admin.health.retry` and `admin.health.forget`.

- [ ] **Step 1: Write the failing tests:**
    - `it counts waiting jobs and the oldest age`: insert 2 `jobs` rows (available_at 5 min and 1 min ago);
      `queueWaiting` is 2 and `oldestWaitingSeconds` is about 300.
    - `it lists failed jobs and retries or forgets one`: insert a `failed_jobs` row. The page shows its job name and an
      error line of at most 200 characters. With the password confirmed, retry moves it to `jobs`, and forget deletes
      it.
    - `it records a push failure without the endpoint`: dispatch a `NotificationFailed` built as in the existing
      `LogPushFailure` test. A `push_failures` row exists whose host and reason contain no `https://` and no endpoint
      path.
    - `it flags a late scheduled command`: `Cache::forever('admin:schedule:reminders:dispatch', now()->subMinutes(40))`
      sets `late` to true. A missing entry is `lastRunAt` null and `late` true.
    - `it prunes push failures after 30 days`.
    - `it answers 404 to a non-admin` for all routes.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement**, with lang keys in en + ms.
- [ ] **Step 4: Run** the file, the full suite and the JS checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: admin app health page with queue, failed jobs, push failures and scheduler`

### Task 8: Docs and the last pass

**Files:**

- Create: `docs/features/admin.md`: who is admin and the commands; each page; what is never shown; the settings
  override and "Use .env value"; disabling; pruning windows (AI calls 90 days, push failures 30 days).
- Modify: `README.md`: an **Admin** row in the features table and `admin:grant` in the setup steps.
- Modify: `CHANGELOG.md`: an [Unreleased] → Added entry.
- Modify: `docs/features/llm.md`: under Configuration, note that `app_settings` overrides the `LLM_*` and
  `OLLAMA_TIMEOUT_MS` keys, and that `RunLlmDraft` now has a fixed 170 s timeout.
- Modify: `resources/js/layouts/admin/Layout.vue`: every link uses a Wayfinder action.

- [ ] **Step 1:** Write the docs.
- [ ] **Step 2: Run** `CI=true composer ci:check`. Expected: exit 0.
- [ ] **Step 3: Commit** `docs: admin area`
