# Admin view: design

Date: 2026-12-24 · Status: draft for Adam's approval

## Why

Adam runs Life3000 on a self-hosted AI model he tunes himself, for real users. Today he can only see how the AI is doing
by running `llm:smoke` or querying the database. Every AI setting (thinking level, limits, models) lives in `.env`, so
changing one means editing the server. There is also no way to see who uses the app or to stop an account, and no view
of the queue, failed jobs or push failures.

The admin view puts those four things on screens only he (and any admin he grants) can open.

## Goals

1. **AI usage and health.** See how fast and how reliably each AI task answers, from the calls already logged.
2. **AI settings.** Change every AI setting from a screen, without touching `.env`, and see what is in effect.
3. **Users.** See who uses the app and how much, and disable or enable an account.
4. **App health.** See the queue, failed jobs, push failures and whether the scheduler runs.

## Non-goals

- No editing of users' data: an admin never sees or changes anyone's meals, weights, cars, photos, chats or AI
  inputs/answers. Counts and times only (privacy, PDPA).
- No impersonation ("log in as").
- No user roles beyond admin / not admin.
- No admin packages (Filament, Nova): one front end, the same look.
- No connection settings on screen: the AI server address, username and password stay in `.env` only.

## Anti-goals (a failure even if it works)

- Anyone who is not an admin can tell the admin area exists (it must answer 404, not 403).
- A setting saved on screen silently does nothing, or the screen shows a value that is not the one in effect.
- An admin can lock themselves out (disable or demote their own account).
- The AI usage or users screen shows any user content.

## Approaches considered

| Approach                                                         | Trade-off                                                                           | Decision                                |
| ---------------------------------------------------------------- | ----------------------------------------------------------------------------------- | --------------------------------------- |
| **Admin area in the app (`/admin`), Inertia + Vue + shadcn-vue** | Same stack, look, tests and auth; more screens to write by hand                     | **Chosen** (Claude's call, Adam agreed) |
| Filament admin panel                                             | Fast tables and forms, but a second front-end stack (Livewire) and a different look | Rejected                                |
| Read-only dashboard, settings stay in `.env`                     | Least work, but Adam asked to change settings on screen                             | Rejected                                |

**Who is admin** (Adam's choice): a `users.is_admin` flag set with an artisan command, not an `.env` list.

**AI settings on screen** (Adam's choice): everything except the connection: AI on/off, thinking level, hourly limits,
model per task, timeout, reply token limit and temperature.

## Design

### Access

- New columns on `users`: `is_admin` (boolean, default false, never mass-assignable), `disabled_at` (nullable
  timestamp), `last_seen_at` (nullable timestamp).
- `php artisan admin:grant {email}` and `php artisan admin:revoke {email}` set the flag. Revoke refuses to remove the
  last admin.
- Gate `admin`: the user is an admin and not disabled. Every `/admin` route uses `auth`, `verified` and this gate; a
  non-admin (or guest after login) gets **404**.
- Changing a setting, disabling or enabling a user, retrying or deleting a failed job needs a recent password
  confirmation (Laravel's `password.confirm`, 3 h).
- The shared Inertia `auth.user` gets `isAdmin`, so the app shows an **Admin** item in the sidebar and the user menu
  only for admins.

### Layout

`/admin` redirects to `/admin/ai`. An admin layout like the settings layout: a side list of four pages, **AI usage**,
**AI settings**, **Users**, **App health**. English and BM strings as for the rest of the app.

### 1. AI usage (`/admin/ai`)

From `llm_requests` (task, model, tokens in/out, `ms`, status, user id, created_at). A period switch: 24 h, 7 days,
30 days.

- **Per task** (meal text, meal photo, fix, receipt, insight, chat): calls, ok share, the failures by code (timeout,
  invalid_json, unavailable…), median and 90th percentile time, average tokens out.
- **Calls per day** for the period, stacked ok / failed (Chart.js, already in the app).
- **Slowest share over 60 s**: how many calls passed Adam's 60 s limit.
- **Last 50 calls**: time, task, model, seconds, tokens in/out, status, user id. No text, no photo.
- `llm_requests` rows older than 90 days are pruned (they are never pruned today).

### 2. AI settings (`/admin/ai/settings`)

A new `app_settings` table (`key` primary, `value` json, `updated_by` user id, timestamps). Each setting shows its
value in effect and where it comes from: **Set here** or **From .env** (with the `.env` value), plus **Use .env value**
to clear the override.

| Setting               | Values                                                             | Notes                                                                                                                                                                     |
| --------------------- | ------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| AI on/off             | switch                                                             | Off hides every AI feature for everyone (the app behaves as with no provider: Estimate, Photo, Fix with AI, receipts, insights' AI and chat are hidden, AI endpoints 404) |
| Thinking level        | model default, low, medium, high, xhigh                            | The four the model accepts                                                                                                                                                |
| Model per task        | text, one per task (meal text, meal photo, receipt, insight, chat) | Fix uses the meal text model, as today                                                                                                                                    |
| Hourly limit per task | whole numbers, 0–1000 (insight: per day)                           | 0 stops that task for users                                                                                                                                               |
| Timeout               | 10–150 s                                                           | Must stay under the queue's retry window (180 s); the job timeout follows it                                                                                              |
| Reply token limit     | 4000–32000                                                         | As `LLM_MAX_TOKENS`                                                                                                                                                       |
| Temperature           | 0–1                                                                | Hard-coded 0.2 today                                                                                                                                                      |

**How overrides take effect:** an `AppSettings` service reads the table (cached, cleared on every save) and writes the
overrides into `config('llm.*')` at boot and before each queued job, so every existing `config('llm.…')` read gets the
value in effect without changing the AI code. AI off sets `llm.driver` to null, which every AI feature already treats as
"no provider". Each save is logged (`Log::info`, key and admin id, never a secret).

### 3. Users (`/admin/users`)

A paged list (25 a page), newest first, with a search on name or email:

- name, email, joined, **last seen** (`last_seen_at`, written by a middleware at most once every 5 minutes), email
  verified, two-factor on, admin badge, disabled badge;
- meals logged, AI calls in the last 30 days.

**Disable** (with a SweetAlert2 confirm): sets `disabled_at`, deletes the user's sessions and remembered logins. A
disabled user cannot log in (the login answers "This account is disabled.") and any open session is logged out on its
next request. **Enable** clears it. An admin cannot disable themselves or another admin.

### 4. App health (`/admin/health`)

- **Queue:** jobs waiting and the age of the oldest.
- **Failed jobs:** count and the last 20 (job, queue, failed at, the exception's first line, cut to 200 characters),
  each with **Retry** and **Delete**.
- **Push failures:** a new `push_failures` table written by the existing `LogPushFailure` listener (host, status,
  expired, reason; no endpoint or keys), pruned after 30 days; count for 24 h / 7 days and the last 20.
- **Scheduler:** when `reminders:dispatch`, `insights:generate` and `model:prune` last finished (stored by the schedule
  on success); flagged when one is late (more than twice its interval).

## Constraints

- Laravel 13, PHP 8.5, Inertia 3 SSR, Vue 3.5 + TS, Tailwind 4, shadcn-vue; the code lives in a new module
  `app/Modules/Admin` with its own routes.php and service provider.
- DTOs for page props; PHPDoc on public methods; Pest feature tests per page and for access; Larastan level as the
  project; Pint; WCAG 2.2 AA (tables with headers, keyboard, focus, contrast); SweetAlert2 for confirms.
- Secrets never reach the screen, logs or tests: no `OLLAMA_*` values, no VAPID keys, no push endpoints.
- A table component is added with shadcn-vue (none exists).

## Calls made after the builder check (Claude's, for Adam to check)

1. **Settings reach a running worker.** After the overrides are applied before each queued job, the AI client
   singleton is rebuilt, and the job's timeout is read when it runs (not fixed at dispatch), so a long-running worker
   never keeps an old model, timeout or thinking level.
2. **AI off with work in flight.** Drafts already queued or running when AI is switched off fail through the existing
   "AI service isn't available" path (the page shows Try again / Dismiss); nothing is silently dropped.
3. **Limit 0 means blocked.** The limiter gets an explicit branch: a limit of 0 refuses every call of that task
   (never "unlimited"), with a test.
4. **Disabled means every way in.** The block sits in one place for all login paths: password login, the two-factor
   challenge, passkeys, remember-me and a session already open (a middleware on every authenticated route). A password
   reset still works but does not log a disabled user in.
5. **Task names.** The usage page maps `llm_requests.task` to names: Meal (typed), Meal (photo), Fix with AI, Receipt,
   Weekly insight, Chat.

## Left to the builder

- Exact page props and DTO names, component split, and chart details.
- How the percentile is computed (Postgres `percentile_cont` is fine).
- Index additions if the usage queries need them.
