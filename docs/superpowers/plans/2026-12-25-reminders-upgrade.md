# Reminders upgrade Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Per-user quiet hours that replace the fixed 09:00–21:00 event window, an in-app notification list (bell)
holding every event reminder, and a road tax expiry date per car with its own reminder type.

**Architecture:** `ReminderWindow` becomes per user (quiet hours from two `users` columns, spanning midnight in the
user's time zone). `ReminderDispatcher` now loops over every active user: inside the existing claim transaction it
writes a bell row with a synchronous `InboxNotification` (Laravel `database` channel, `notifications` table) for events,
and queues the unchanged push-only `ReminderNotification` only when push is configured and the user has a device. The
Vehicles module gets `vehicles.road_tax_expires_on`, a status enum, UI, and a `RoadTaxReminders` source registered in
`config/reminders.php`.

**Tech Stack:** Laravel 13, PHP 8.5, Inertia 3 + Vue 3.5 TS, Tailwind 4, shadcn-vue, `@lucide/vue`, Pest v4, Vitest
(`vp test`), PostgreSQL, laravel-notification-channels/webpush.

**Spec:** `docs/superpowers/specs/2026-12-25-reminders-upgrade-design.md` (read it first; copy is exact there).

## Global Constraints

- English first; every new UI, toast, validation and push string also goes into `lang/ms.json` for parity (the
  `TranslationParityTest` needs both). Terms: road tax "cukai jalan", quiet hours "waktu senyap", notifications
  "pemberitahuan".
- WCAG 2.2 AA and the UI guide `.superpowers/sdd/designs/ui-guide.md` for every UI task: 44 px targets (`h-11` /
  `size-11`), visible focus, status never by colour alone, `@lucide/vue` icons (`aria-hidden="true"` beside text,
  an accessible name when icon-only), no page-level horizontal scroll at 360 px, CSS tokens not raw hex, counts
  announced as sentences, empty states that guide. Its pre-delivery checklist applies to Tasks 2, 4 and 5.
- Form buttons sit on the right (`FormActions`); SweetAlert2 (`useConfirm`) only for destructive confirms.
- PHPDoc on every public method, model and DTO; DTOs are `final readonly` classes in the module's `Data/` for every
  Inertia prop and structured value between layers, never bare arrays.
- Module layout: code in `app/Modules/<Name>/` with its own `routes.php`; a `ReminderSource` lives in the owning
  module's `Reminders/`; the Reminders engine imports no source.
- User scoping: every query goes through the signed-in user (`$request->user()->vehicles()->findOrFail()`,
  `$user->notifications()`); no other user's rows are ever read, changed or shown.
- Disabled users (`users.disabled_at` not null) get no pushes and no bell entries.
- Send once: every push and bell row comes from a `ReminderLog::claim()` win inside the same `DB::transaction`; never
  check-then-insert.
- Time: "today" and local time come from `users.timezone` (`$user->today()`, `$now->setTimezone($user->timezone)`);
  app time zone stays UTC. Every test that depends on now freezes it with `$this->travelTo(...)`.
- One migration per schema change, named `2026_12_29_00000N_…`, each with a working `down()`.
- Push and bell text: fixed copy plus car name, plate and dates only.
- Commit format `<type>: <short description>`; no `Co-Authored-By` or any AI attribution line.
- Checks before each commit: the task's tests, the full suite (`php artisan test --compact`), `vendor/bin/phpstan`,
  `vendor/bin/pint`, `npx vp check --fix resources`, `npm run types:check`, `npm run test:js`; after any route change
  `php artisan wayfinder:generate --with-form`.

## Review Focus

1. A user in `America/New_York` with quiet hours 22:00–07:00 gets an event at 07:00 New York time, not at 07:00 Kuala
   Lumpur or UTC → Task 1 test `it applies quiet hours in the user's own time zone`.
2. A freshly created user (an in-memory model that was never reloaded, as in `actingAs`) has quiet hours 22:00–07:00,
   not "off" → Task 1 test `it gives new users quiet hours from 22:00 to 07:00`.
3. A disabled account without any device (now looped over, since the dispatcher no longer needs a device) gets no
   bell row → Task 3 test `it gives a disabled account no push and no bell row`.
4. Deleting car 1 removes its bell items but keeps car 10's (`vehicle:1:` is a prefix of nothing else, `/vehicles/1`
   must not match `/vehicles/10`) → Task 5 test `it removes only that car's bell items`.
5. Road tax "today" at 00:30 in Kuala Lumpur (16:30 UTC the day before) uses the local date → Task 6 test `it uses the
   user's local day`.

---

### Task 1: Quiet hours in the reminder engine

**Files:**

- Create: `database/migrations/2026_12_29_000001_add_quiet_hours_to_users_table.php`: `time('quiet_from')->nullable()
  ->default('22:00')`, `time('quiet_until')->nullable()->default('07:00')`.
- Modify: `app/Models/User.php`: add both to `#[Fillable]`, `protected $attributes = ['quiet_from' => '22:00:00',
  'quiet_until' => '07:00:00']` (same values as the column defaults, so unsaved/never-reloaded models agree),
  `@property string|null $quiet_from` / `$quiet_until` ('HH:MM:SS' local wall-clock; both null = off).
- Modify: `app/Modules/Reminders/Services/ReminderWindow.php`.
- Modify: `app/Modules/Reminders/Services/ReminderDispatcher.php` (`run`, `runFor`): build the window per user.
- Modify: `config/reminders.php`: remove `event_window`; add `'quiet_max_minutes' => 1200` with a comment.
- Test: `tests/Unit/Reminders/ReminderWindowTest.php` (rewrite), `tests/Feature/Reminders/ReminderDispatcherTest.php`,
  `tests/Feature/Reminders/QuietHoursTest.php` (create; Task 2 adds to it).

**Interfaces:**

- Produces:
    - `new ReminderWindow(int $nudgeMinutes, ?string $quietFrom = null, ?string $quietUntil = null)` ('HH:MM' or
      'HH:MM:SS'; both null = no quiet hours).
    - `ReminderWindow::forUser(User $user): self` (nudge minutes from `reminders.nudge_window_minutes`).
    - `isOpen(ReminderKind $kind, CarbonImmutable $localNow, ?string $time): bool`: Event → not quiet; Nudge → inside
      `[time, min(time + nudgeMinutes, 1440))` and not quiet; Nudge with `$time === null` → false.
    - `isQuiet(CarbonImmutable $localNow): bool`: with minute `m`, `from < until ? from ≤ m < until : m ≥ from || m < until`.
    - `ReminderWindow::span(string $from, string $until): int`: minutes from start to end going forward,
      `(until − from + 1440) % 1440`.
    - `fromConfig()` is removed.

- [ ] **Step 1: Write the failing tests**
    - Unit (KL moments via the existing `klTime()` helper):
        - `it opens events outside quiet hours only`: window `(120, '22:00', '07:00')`: 21:59 true, 22:00 false,
          03:00 false, 06:59 false, 07:00 true.
        - `it opens events all day without quiet hours`: `(120)`: 00:00 true, 03:00 true, 23:59 true.
        - `it handles quiet hours inside one day`: `(120, '13:00', '14:00')`: 12:59 true, 13:00 false, 13:59 false,
          14:00 true.
        - `it opens nudge windows at the chosen time`: keep the existing dataset with `(120)`.
        - `it trims nudge windows by quiet hours`: `(120, '22:00:00', '07:00:00')`: chosen 06:30 → 06:30 false, 06:59
          false, 07:00 true, 08:29 true, 08:30 false; chosen 23:00 → 23:00 false, 23:59 false; chosen 21:00 → 21:59
          true, 22:00 false.
        - `it measures quiet hours across midnight`: `span('22:00', '07:00')` 540, `span('13:00', '14:00')` 60,
          `span('08:00', '04:00')` 1200, `span('22:00:00', '07:00:00')` 540.
    - Feature, `QuietHoursTest.php`:
        - `it gives new users quiet hours from 22:00 to 07:00`: `User::factory()->create()` has `quiet_from`
          `'22:00:00'`, `quiet_until` `'07:00:00'` both in memory and after `fresh()`.
    - Feature, `ReminderDispatcherTest.php` (beforeEach unchanged: now `2026-12-22 02:00:00` UTC, KL user with a
      device; KL users keep the default 22:00–07:00):
        - Rewrite `it skips users without a device, with the type off, or outside the window` as `it skips a type
          that is off and events in quiet hours`: type off → 0; on, at `2026-12-22 14:00:00` (22:00 KL) → 0; at
          `2026-12-21 23:00:00` (07:00 KL) → 1 and `sentLog()` one row. (The "no device" part moves to Task 3.)
        - `it holds events during quiet hours and sends them when they end`: due at `2026-12-21 22:30:00` (06:30 KL)
          → 0, `sentLog()` `[]`; at `2026-12-21 23:00:00` (07:00 KL) → 1.
        - `it sends events at any hour with quiet hours off`: user `quiet_from`/`quiet_until` null, at
          `2026-12-21 19:00:00` (03:00 KL) → 1.
        - `it sends a nudge late when its window starts in quiet hours`: nudge, default time `06:30`, at
          `2026-12-21 22:30:00` → 0, at `2026-12-21 23:00:00` → 1.
        - `it skips a nudge whose window lies inside quiet hours`: nudge `23:00`, at `2026-12-22 15:00:00` (23:00 KL)
          and `2026-12-22 15:45:00` (23:45 KL) → 0 both, `sentLog()` `[]`.
        - `it applies quiet hours in the user's own time zone`: an `America/New_York` user with a device, quiet
          22:00–07:00, the KL user's type off; event due; at `2026-12-22 11:45:00` (06:45 New York) → 0; at
          `2026-12-22 12:00:00` (07:00 New York) → 1, sent to the New York user only.
        - Keep `it opens nudges at the user local time` passing (07:30 is outside quiet hours).
- [ ] **Step 2: Run** `php artisan test --compact tests/Unit/Reminders/ReminderWindowTest.php
      tests/Feature/Reminders/ReminderDispatcherTest.php tests/Feature/Reminders/QuietHoursTest.php`. Expected: FAIL
      (constructor signature, missing columns).
- [ ] **Step 3: Implement** the migration, the `User` changes, `ReminderWindow` and the dispatcher (call
      `ReminderWindow::forUser($user)` in `runFor`; drop the `$window` parameter).
- [ ] **Step 4: Run** the three files, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: quiet hours replace the fixed reminder window`

### Task 2: Quiet hours setting in Settings → Notifications

**Files:**

- Create: `app/Modules/Reminders/Rules/QuarterHour.php`: `ValidationRule`, message "Choose a time on the quarter hour
  (:00, :15, :30 or :45)." (moved from `UpdateReminderPreferencesRequest::quarterHour()`, which now uses it).
- Create: `app/Modules/Reminders/Data/QuietHoursData.php`: `from: ?string`, `until: ?string` ('HH:MM');
  `static fromUser(User $user): self`.
- Create: `app/Modules/Reminders/Http/Requests/UpdateQuietHoursRequest.php`: `enabled` required boolean; `from` and
  `until` `bail`, `nullable`, `required_if_accepted:enabled`, `date_format:H:i`, `new QuarterHour`; `until`: differs
  from `from` ("Pick different start and end times.") and `ReminderWindow::span(from, until) <=
  config('reminders.quiet_max_minutes')` ("Quiet hours can be at most 20 hours, so reminders still have time to reach
  you."); `quietHours(): QuietHoursData` (nulls when not enabled).
- Create: `app/Modules/Reminders/Http/Controllers/QuietHoursController.php`: `update(UpdateQuietHoursRequest $request):
  RedirectResponse`: saves both columns on the signed-in user, toast "Quiet hours saved.", redirect
  `notifications.edit`.
- Modify: `app/Modules/Reminders/routes.php`: `PUT settings/notifications/quiet-hours` → name
  `notifications.quiet-hours.update`.
- Modify: `app/Modules/Reminders/Http/Controllers/NotificationSettingsController.php` (`edit`): props `quietHours`
  (`QuietHoursData`) and `nudgeWindowMinutes` (`config('reminders.nudge_window_minutes')`).
- Create: `resources/js/lib/quietHours.ts`: `quarterHours(locale: string): { value: string; label: string }[]` (moved
  from `ReminderChoices.vue`), `isQuietMinute(minute: number, from: string | null, until: string | null): boolean`,
  `nudgeSilenced(time: string, from: string | null, until: string | null, windowMinutes: number): boolean` (every
  minute of `[time, min(time + window, 1440))` is quiet).
- Create: `resources/js/components/reminders/QuietHours.vue`: card "Quiet hours"; checkbox "No notifications between"
    - two quarter-hour Selects labelled "From" and "Until"; helper "Times are in your time zone (:zone). Reminders due
      then wait until :time."; own form and `SaveButton` in `FormActions`; errors under the fields with
      `aria-describedby` / `aria-invalid`.
- Modify: `resources/js/components/reminders/ReminderChoices.vue`: use `quarterHours`; under a nudge for which
  `nudgeSilenced(...)` is true (form's current time and the saved quiet hours), the note ":time is inside your quiet
  hours, so this reminder won't be sent." (`text-muted-foreground`, an `Info` icon `aria-hidden`, referenced by the
  time select's `aria-describedby`).
- Modify: `resources/js/pages/settings/Notifications.vue` (QuietHours above ReminderChoices; new props),
  `resources/js/types/reminders.ts` (`QuietHours = { from: string | null; until: string | null }`).
- Modify: `lang/en.json`, `lang/ms.json`.
- Test: `tests/Feature/Reminders/QuietHoursTest.php`, `tests/Feature/Reminders/NotificationSettingsTest.php`,
  `tests/js/lib/quietHours.test.ts`.

**Interfaces:**

- Consumes: `ReminderWindow::span()` (Task 1).
- Produces: route `notifications.quiet-hours.update`; props `quietHours`, `nudgeWindowMinutes`; `QuarterHour` rule.

- [ ] **Step 1: Write the failing tests**
    - `QuietHoursTest.php` (`withoutVite()`, KL user):
        - `it shows quiet hours in the settings`: GET `notifications.edit` → `quietHours` `{from: '22:00', until:
          '07:00'}`, `nudgeWindowMinutes` 120.
        - `it saves quiet hours`: PUT `{enabled: true, from: '23:00', until: '06:30'}` → redirect
          `notifications.edit`, flash toast "Quiet hours saved.", `fresh()` `'23:00:00'` / `'06:30:00'`.
        - `it turns quiet hours off`: PUT `{enabled: false, from: '22:00', until: '07:00'}` → both null; the page then
          shows `quietHours` `{from: null, until: null}`.
        - `it accepts quiet hours of exactly 20 hours`: `08:00`–`04:00` saved.
        - `it refuses bad quiet hours` (dataset → field, message): `22:00`/`22:00` → `until` "Pick different start and
          end times."; `08:00`/`04:15` → `until` "Quiet hours can be at most 20 hours, so reminders still have time to
          reach you."; `22:10`/`07:00` → `from` quarter-hour message; enabled with no `from` → `from` required;
          `25:00` → `from` invalid format. User unchanged in each.
        - `it only changes the signed-in user's quiet hours`: another user keeps `'22:00:00'`.
        - `it refuses guests`: PUT as guest → redirect to `login`.
    - `NotificationSettingsTest.php`: existing quarter-hour test still passes with the moved rule.
    - `quietHours.test.ts`:
        - `nudgeSilenced('23:00', '22:00', '07:00', 120)` true; `('06:30', '22:00', '07:00', 120)` false; `('07:00',
          '22:00', '07:00', 120)` false; `('21:00', '22:00', '07:00', 120)` false; `('22:00', '22:00', '07:00', 120)`
          true; `('20:00', null, null, 120)` false; `('13:15', '13:00', '16:00', 120)` true.
        - `isQuietMinute(0, '22:00', '07:00')` true, `(420, '22:00', '07:00')` false, `(780, '13:00', '14:00')` true.
        - `quarterHours('en')` has 96 entries, first value `'00:00'`, last `'23:45'`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Reminders/QuietHoursTest.php
      tests/Feature/Reminders/NotificationSettingsTest.php` and `npm run test:js -- tests/js/lib/quietHours.test.ts`.
      Expected: FAIL.
- [ ] **Step 3: Implement** the rule, DTO, request, controller, route, props, TS helper and the two components, with
      en + ms strings; run `php artisan wayfinder:generate --with-form`.
- [ ] **Step 4: Run** the files, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: quiet hours setting on the notifications page`

### Task 3: Bell storage and delivery

**Files:**

- Create: `database/migrations/2026_12_29_000002_create_notifications_table.php`: `uuid('id')->primary()`,
  `string('type', 40)`, `string('notifiable_type')`, `foreignId('notifiable_id')->constrained('users')
  ->cascadeOnDelete()` (only users are notifiable; comment why), `jsonb('data')`, `timestampTz('read_at')->nullable()`,
  `timestampsTz()`; indexes `['notifiable_type', 'notifiable_id', 'read_at']` and `created_at`.
- Create: `app/Modules/Reminders/Notifications/InboxNotification.php`: not queued;
  `__construct(public readonly string $type, public readonly Reminder $reminder)`; `via(): ['database']`;
  `databaseType(object $notifiable): string` → `$this->type`; `toDatabase(object $notifiable): array{subject: string,
  title: string, body: string, url: string}`.
- Create: `app/Modules/Reminders/Models/InboxItem.php`: `extends DatabaseNotification`, `Prunable`; `prunable()` →
  `created_at` older than `reminders.inbox_ttl_days`.
- Modify: `config/reminders.php`: `'inbox_ttl_days' => 90`, `'inbox_per_page' => 20`.
- Modify: `app/Modules/Reminders/Services/ReminderDispatcher.php`:
    - `run()` no longer returns early without VAPID; loops `whereNull('disabled_at')` users (no `whereHas`), with
      `withExists('pushSubscriptions')`.
    - Per user `$canPush = $this->push->available() && $user->push_subscriptions_exists`; nudge sources are skipped
      (before `due()`, so nothing is claimed) when `! $canPush`.
    - `send()`: inside the existing transaction, after the claims: Event → `$user->notifyNow(new
      InboxNotification($source->type(), $reminder))`; then, when `$canPush`, the existing `$user->notify(new
      ReminderNotification(...))`. Returns true when either happened.
    - Return value and class PHPDoc: "number of reminders delivered (bell and/or push)".
- Modify: `app/Modules/Reminders/Console/DispatchRemindersCommand.php`: always runs; without VAPID first warns "Web push
  is not configured (VAPID keys missing). Reminders go to the in-app list only."; then prints "Sent :n reminder
  notifications." (`"Sent {$n} reminder notifications."`).
- Modify: `routes/console.php`: add `InboxItem::class` to the `model:prune` list and its comment ("bell items after
  reminders.inbox_ttl_days").
- Test: `tests/Feature/Reminders/ReminderDispatcherTest.php`, `tests/Feature/Reminders/InboxDeliveryTest.php`
  (create), `tests/Feature/Reminders/TestNotificationTest.php`.

**Interfaces:**

- Consumes: `ReminderWindow::forUser()` (Task 1).
- Produces: table `notifications` (`type` = reminder type, `data` = `{subject, title, body, url}`), `InboxNotification`,
  `InboxItem` (model for prune and queries), `User::notifications()` / `unreadNotifications()` (Laravel's `Notifiable`).

- [ ] **Step 1: Write the failing tests** (`Notification::fake()` unless stated; same beforeEach as the dispatcher
      test)
    - `InboxDeliveryTest.php`:
        - `it puts an event in the bell and pushes it`: event due → returns 1;
          `Notification::assertSentTo($user, InboxNotification::class, fn ($n, $channels) => $channels === ['database']
          && $n->type === 'fake' && $n->reminder->title === 'Title')`; `ReminderNotification` sent once.
        - `it puts an event in the bell for a user without a device`: a second KL user with no device → returns 2 in
          total; that user gets `InboxNotification`, no `ReminderNotification`; `sentLog()` has their row.
        - `it keeps nudges out of the bell`: nudge `10:00` with a device → `ReminderNotification` sent,
          `InboxNotification` not sent.
        - `it skips nudges for users who cannot get a push`: nudge, user's device deleted → returns 0, `sentLog()`
          `[]`; same with a device but VAPID keys empty.
        - `it sends to the bell only without VAPID keys`: VAPID empty, event due → returns 1, `InboxNotification`
          sent, `ReminderNotification` not; `reminders:dispatch` output contains "Reminders go to the in-app list only."
          and "Sent 0 reminder notifications." on the second run (already claimed), exit 0.
        - `it gives a disabled account no push and no bell row`: two disabled users, one with a device, one without;
          event due → returns 0, nothing sent to either, `sentLog()` `[]`.
        - `it writes the bell row together with the claim and the push job`: real `ChannelManager`, `queue.default`
          `database` → `DB::table('notifications')->count()` 1 with `type` `'fake'` and `data` `{"subject": "a",
          "title": "Title", "body": "Body", "url": "/x"}`, `jobs` 1, `sentLog()` 1.
        - `it rolls the bell row back when the push job cannot be queued`: as above with
          `queue.connections.database.table` `missing_jobs` → `notifications` 0, `sentLog()` `[]`, `QueryException`
          reported.
        - `it prunes bell items after 90 days`: the `model:prune` schedule command contains `InboxItem`; rows created
          91 and 89 days ago → only the 89-day row remains after `model:prune --model=InboxItem`.
        - `it removes the bell with the account`: user with two bell rows deleted → `notifications` count 0.
    - `TestNotificationTest.php`: `it never puts the test push in the bell`: POST `notifications.test` →
      `InboxNotification` not sent.
    - `ReminderDispatcherTest.php`: replace `it does nothing without VAPID keys` (now covered above) and update
      expected command output to "Sent 1 reminder notifications."; `it sends nothing to a disabled account` also
      asserts `InboxNotification` not sent.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Reminders`. Expected: FAIL.
- [ ] **Step 3: Implement** the migration, notification, model, config, dispatcher, command and prune entry.
- [ ] **Step 4: Run** the folder, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: keep event reminders in an in-app list`

### Task 4: Bell button and Notifications page

**Files:**

- Create: `app/Modules/Reminders/Data/InboxItemData.php`: `id: string`, `type: string`, `title`, `body`, `url`,
  `unread: bool`, `localDate: string` (Y-m-d in the user's zone), `localTime: string` (HH:MM), `today: bool`;
  `static fromNotification(DatabaseNotification $n, User $user): self`.
- Create: `app/Modules/Reminders/Http/Controllers/InboxController.php`: `index(Request $request): Response` renders
  `inbox/Index` with `items` (the user's notifications, `created_at` desc then `id` desc, `paginate(config(
  'reminders.inbox_per_page'))->withQueryString()->through(...)`) and `hasDevices: bool`; after building the page,
  `$user->unreadNotifications()->update(['read_at' => now()])`.
- Modify: `app/Modules/Reminders/routes.php`: `GET inbox` (`web`, `auth`, `verified`) → name `inbox.index`.
- Modify: `app/Http/Middleware/HandleInertiaRequests.php` (`share`): `'inbox' => fn () => $user ? ['unread' =>
  $user->unreadNotifications()->count()] : null` (a closure, so it is resolved after the controller marked items read).
- Modify: `resources/js/types/global.d.ts` (`inbox: { unread: number } | null`), `resources/js/types/reminders.ts`
  (`InboxItem`).
- Create: `resources/js/lib/inbox.ts`: `badgeText(count: number): string` ('' at 0, the number up to 9, '9+' above).
- Create: `resources/js/components/reminders/InboxBell.vue`: a `Link` to `inbox.index`, `size-11`, `Bell` icon
  `aria-hidden`, `aria-label` `$t('Notifications')` at 0 or `$t('Notifications, :count unread', { count })`, badge (`badgeText`, `aria-hidden="true"`) only when unread > 0, plus one
  `sr-only` `role="status" aria-atomic="true"` element with ":count unread notifications" (empty at 0).
- Modify: `resources/js/components/AppSidebarHeader.vue`: `InboxBell` at the right (`ml-auto`), all widths.
- Create: `resources/js/pages/inbox/Index.vue`: heading "Notifications"; sections "Today" and "Earlier" (`h2`), each a
  list of links (whole row ≥ 44 px) with title, body, `localTime` for today or `formatDate(localDate)` otherwise, and a
  "New" text badge when `unread`; empty state copy and the "Turn on push notifications" link (to
  `notifications.edit`, only when `!hasDevices`) from the spec; "Newer" / "Older" page links as in
  `components/vehicles/ServiceHistory.vue`.
- Modify: `resources/js/components/reminders/ReminderChoices.vue`: the no-device note text from the spec.
- Modify: `lang/en.json`, `lang/ms.json`.
- Test: `tests/Feature/Reminders/InboxTest.php` (create), `tests/js/lib/inbox.test.ts` (create).

**Interfaces:**

- Consumes: `notifications` table and `User::notifications()` (Task 3).
- Produces: route `inbox.index`; shared prop `inbox.unread`; page `inbox/Index` with `items: Paginated<InboxItem>`,
  `hasDevices`.

- [ ] **Step 1: Write the failing tests** (`withoutVite()`; now frozen at `2026-12-22 02:00:00` UTC; KL user; rows
      made with `$user->notifyNow(new InboxNotification(...))` or a helper that inserts them with a given
      `created_at`)
    - `it shares the unread count`: 3 unread and 1 read for the user, 2 unread for another user → GET `dashboard` →
      `inbox.unread` 3.
    - `it lists the user's notifications newest first, 20 a page`: 25 rows a minute apart → `items.data` 20,
      `items.last_page` 2, `items.data.0.title` is the newest; page 2 has 5.
    - `it marks everything read after showing it`: 2 unread → first GET: `items.data.0.unread` true, `inbox.unread` 0;
      DB unread count 0; second GET: `items.data.0.unread` false.
    - `it groups by the user's day`: rows at `2026-12-21 16:30:00` UTC → `today` true, `localDate` `'2026-12-22'`,
      `localTime` `'00:30'`; at `2026-12-21 15:59:00` UTC → `today` false, `localDate` `'2026-12-21'`.
    - `it never shows another user's notifications`: the other user's title absent from the response; GET as the other
      user does not mark the first user's rows read.
    - `it tells users without a device how to turn on push`: `hasDevices` false; after `pushDevice($user)` true.
    - `it shows an empty list`: `items.data` `[]`.
    - `it refuses guests`: GET `inbox.index` → redirect to `login`.
    - `inbox.test.ts`: `badgeText(0)` `''`, `(3)` `'3'`, `(9)` `'9'`, `(10)` `'9+'`, `(120)` `'9+'`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Reminders/InboxTest.php` and `npm run test:js --
      tests/js/lib/inbox.test.ts`. Expected: FAIL.
- [ ] **Step 3: Implement** DTO, controller, route, shared prop, types, helper, bell, page and the Settings note,
      with en + ms strings; run `php artisan wayfinder:generate --with-form`.
- [ ] **Step 4: Run** the files, the full suite and the checks; check the UI guide's pre-delivery list at 360 px in
      light and dark. Expected: PASS.
- [ ] **Step 5: Commit** `feat: notification bell and inbox page`

### Task 5: Road tax date per car

**Files:**

- Create: `database/migrations/2026_12_29_000003_add_road_tax_expires_on_to_vehicles_table.php`:
  `date('road_tax_expires_on')->nullable()`.
- Modify: `app/Modules/Vehicles/Models/Vehicle.php`: fillable `road_tax_expires_on`, cast `immutable_date:Y-m-d`,
  `@property`; in `booted()` `deleting` also deletes the owner's bell items for this car:
  `$vehicle->user->notifications()->where(fn ($q) => $q->where('data->subject', 'like', "vehicle:{$id}:%")
  ->orWhere('data->url', "/vehicles/{$id}"))->delete()`.
- Create: `app/Modules/Vehicles/Enums/RoadTaxStatus.php`: `NotSet = 'not_set'`, `Valid = 'valid'`, `ExpiringSoon =
  'expiring_soon'`, `Expired = 'expired'`; `static of(?CarbonInterface $expiresOn, CarbonImmutable $today): self`
  (more than 30 days → Valid; 0–30 → ExpiringSoon; below 0 → Expired).
- Create: `app/Modules/Vehicles/Data/RoadTaxData.php`: `expiresOn: ?string` (Y-m-d), `status: string`, `daysLeft:
  ?int` (whole days from the user's today, negative when expired); `static of(Vehicle $vehicle, CarbonImmutable $today):
  self`.
- Modify: `app/Modules/Vehicles/Data/VehicleData.php`: new `public RoadTaxData $roadTax`; `from(Vehicle $vehicle,
  VehicleOverview $overview, CarbonImmutable $today): self`; update both calls in `VehicleController`.
- Modify: `app/Modules/Vehicles/Http/Requests/UpdateVehicleRequest.php`: `road_tax_expires_on` →
  `['nullable', ...self::roadTaxDateRules($this->user())]`; `public static function roadTaxDateRules(User $user):
  list<string>` → `date_format:Y-m-d`, `after_or_equal:{today − 2 years}`, `before_or_equal:{today + 2 years}`
  (user's today). `StoreVehicleRequest` inherits it.
- Create: `app/Modules/Vehicles/Http/Requests/UpdateRoadTaxRequest.php`: `road_tax_expires_on` → `['required',
  ...UpdateVehicleRequest::roadTaxDateRules($this->user())]`.
- Create: `app/Modules/Vehicles/Http/Controllers/RoadTaxController.php`: `update(UpdateRoadTaxRequest $request, int
  $vehicle): RedirectResponse`: `findOrFail` through the user's cars, toast "Road tax date saved.", `back()`.
- Modify: `app/Modules/Vehicles/routes.php`: `PUT vehicles/{vehicle}/road-tax` → name `vehicles.road-tax.update`,
  `whereNumber('vehicle')`.
- Modify: `app/Modules/Account/Services/DataExport.php` (`cars`): column `road_tax_expires_on` after `plate`.
- Modify: `resources/js/types/vehicles.ts` (`RoadTaxStatus`, `RoadTax`, `Vehicle.roadTax`), `resources/js/lib/vehicles.ts`
  (`renewalDate(ymd: string): string` = same day next year, 29 Feb → 28 Feb).
- Create: `resources/js/components/vehicles/RoadTaxBadge.vue` (text per the spec, colours as `ServiceStatusBadge`:
  expired → overdue, expiring_soon → due_soon, valid → ok; renders nothing for not_set),
  `resources/js/components/vehicles/RoadTaxForm.vue` (one date input "Road tax expires on", `SaveButton` in
  `FormActions`, PUTs `vehicles.road-tax.update`, emits `saved`), `resources/js/components/vehicles/RoadTaxCard.vue`
  (card "Road tax": date + badge + "Renewed" opening a `VehicleSheet` with `RoadTaxForm` pre-filled with
  `renewalDate(expiresOn)`; empty state "Add your road tax expiry date to get reminders." + "Add date"; "Renewed
  already? Update the date." when `daysLeft < -30`).
- Modify: `resources/js/pages/vehicles/Show.vue` (card between header and "Update odometer"),
  `resources/js/pages/vehicles/Index.vue` (badge when expiring_soon / expired),
  `resources/js/components/vehicles/VehicleForm.vue` (optional date field "Road tax expires on" with helper "We'll
  remind you 30 and 7 days before, on the day, and once after."; visible in the edit form).
- Modify: `lang/en.json`, `lang/ms.json`.
- Test: `tests/Feature/Vehicles/RoadTaxTest.php` (create), `tests/Unit/Vehicles/RoadTaxStatusTest.php` (create),
  `tests/Feature/Vehicles/VehicleDataTest.php`, `tests/Feature/Account/DataExportTest.php`,
  `tests/js/lib/vehicles.test.ts` (create).

**Interfaces:**

- Consumes: `notifications` table (Task 3) for the delete clean-up.
- Produces: `vehicles.road_tax_expires_on`; `RoadTaxStatus`; `RoadTaxData`; prop `vehicle.roadTax` / `vehicles.*.roadTax`
  as `{expiresOn, status, daysLeft}`; route `vehicles.road-tax.update`.

- [ ] **Step 1: Write the failing tests** (now frozen at `2026-12-22 02:00:00` UTC; KL user)
    - Unit `it works out the road tax status` (today `2026-12-22`): null → not_set; `2027-01-22` → valid;
      `2027-01-21` → expiring_soon; `2026-12-22` → expiring_soon; `2026-12-21` → expired.
    - `it saves the road tax date with the car`: POST `vehicles.store` with `road_tax_expires_on` `'2027-03-14'` →
      stored; PUT `vehicles.update` with `''` → null.
    - `it renews road tax from the car page`: PUT `vehicles.road-tax.update` `'2028-03-14'` → stored, toast "Road tax
      date saved.".
    - `it refuses road tax dates out of range` (dataset, both endpoints): `'2024-12-21'`, `'2028-12-23'`,
      `'14/03/2027'` → error on `road_tax_expires_on`; `'2024-12-22'` and `'2028-12-22'` accepted; missing on the
      renewal endpoint → required.
    - `it keeps other users' cars out of reach`: PUT `vehicles.road-tax.update` on another user's car → 404, unchanged.
    - `it shows the road tax on the car page and the list`: expiry `2027-01-21` → `vehicle.roadTax` `{expiresOn:
      '2027-01-21', status: 'expiring_soon', daysLeft: 30}` on `vehicles.show`; `vehicles.0.roadTax.status`
      `'expiring_soon'` on `vehicles.index`; a car without a date → `{expiresOn: null, status: 'not_set', daysLeft:
      null}`.
    - `it uses the user's today for the status`: now `2026-12-21 16:30:00` UTC, expiry `2026-12-21` → `expired`,
      daysLeft −1.
    - `it removes only that car's bell items`: car A; bell rows with subject `vehicle:{A}:road_tax` url `/vehicles/{A}`,
      subject `summary` url `/vehicles/{A}`, subject `vehicle:{A}0:road_tax` url `/vehicles/{A}0`, and an `insight:1`
      row → delete car A → only the `{A}0` and insight rows remain; another user's rows untouched.
    - `DataExportTest`: `it exports the road tax date`: `cars.csv` header has `road_tax_expires_on` after `plate`; the
      car's row has `2027-03-14`.
    - `VehicleDataTest`: update for the new `from()` signature.
    - `vehicles.test.ts`: `renewalDate('2027-03-14')` `'2028-03-14'`; `renewalDate('2028-02-29')` `'2029-02-28'`;
      `renewalDate('2026-12-31')` `'2027-12-31'`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Vehicles tests/Unit/Vehicles
      tests/Feature/Account/DataExportTest.php` and `npm run test:js -- tests/js/lib/vehicles.test.ts`. Expected: FAIL.
- [ ] **Step 3: Implement** migration, model, enum, DTOs, requests, controller, route, export column and the UI, with
      en + ms strings; run `php artisan wayfinder:generate --with-form`.
- [ ] **Step 4: Run** the files, the full suite and the checks; check the UI guide's pre-delivery list (car list at
      360 px with a long badge). Expected: PASS.
- [ ] **Step 5: Commit** `feat: road tax expiry date per car`

### Task 6: Road tax reminders, docs and the full check

**Files:**

- Create: `app/Modules/Vehicles/Enums/RoadTaxStage.php`: `D30 = 'd30'`, `D7 = 'd7'`, `D0 = 'd0'`, `Expired =
  'expired'`; `static forDaysLeft(int $days): ?self` (30…8 D30, 7…1 D7, 0 D0, −1…−30 Expired, else null).
- Create: `app/Modules/Vehicles/Reminders/RoadTaxReminders.php` implementing `ReminderSource`: type `road_tax`, Event,
  label "Road tax reminders", description "30 and 7 days before your road tax expires, on the day, and once after it
  lapses.", default on, no time. `due()`: for each of the user's cars with a date and a stage (today =
  `$localNow->startOfDay()`), a `Reminder` with subject `vehicle:{id}:road_tax`, due key `"{stage}|{Y-m-d}"`, title and
  body from the spec's table (dates via `DisplayDate::format`), url `route('vehicles.show', $vehicle, absolute:
  false)`. `summary()`: subject `summary`, due key `''`, "Road tax needs attention", ":count cars have road tax expiring
  soon or expired.", url `route('vehicles.index', absolute: false)`.
- Modify: `config/reminders.php` `sources`: `ServiceDueReminders`, `RoadTaxReminders`, `WeighInNudge`, `MealLogNudge`,
  `WeeklyInsightReady`.
- Modify: `lang/en.json`, `lang/ms.json`.
- Modify: `README.md` (Reminders row: quiet hours, bell, road tax; Vehicles row: road tax date), `CHANGELOG.md`
  ([Unreleased] → Added: quiet hours, bell, road tax; Changed: events no longer limited to 09:00–21:00; note the
  first-run burst for users without a device), `docs/features/reminders.md` (What users get, How it works diagram,
  Windows → quiet hours, bell storage and send-once, Configuration keys `quiet_max_minutes`, `inbox_ttl_days`,
  `inbox_per_page`, Data, Tests, Known limits), `docs/features/vehicles.md` (road tax: data, status, routes, reminder
  stages).
- Test: `tests/Feature/Vehicles/RoadTaxRemindersTest.php` (create), `tests/Unit/Vehicles/RoadTaxStageTest.php`
  (create), `tests/Feature/Reminders/NotificationSettingsTest.php`.

**Interfaces:**

- Consumes: `Vehicle::road_tax_expires_on` (Task 5); `InboxNotification` delivery (Task 3); `ReminderSource`.
- Produces: reminder type `road_tax`.

- [ ] **Step 1: Write the failing tests** (now frozen at `2026-12-22 02:00:00` UTC; KL user; car "Myvi", plate
      "WXY 1234"; a `roadTaxReminders($user)` helper calling `due()` with `now()->setTimezone($user->timezone)`)
    - Unit `it picks the reminder stage`: 31 null, 30 d30, 8 d30, 7 d7, 1 d7, 0 d0, −1 expired, −30 expired, −31 null.
    - `it reminds 30 days before`: expiry `2027-01-21` → `toEqual([new Reminder("vehicle:{$car->id}:road_tax",
      'd30|2027-01-21', 'Road tax expires in 30 days', 'Myvi (WXY 1234): expires on Jan 21, 2027',
      "/vehicles/{$car->id}")])`.
    - `it reminds in the last week and on the day`: `2026-12-29` → d7 "Road tax expires in 7 days"; `2026-12-23` →
      d7 "Road tax expires tomorrow"; `2026-12-22` → d0 "Road tax expires today".
    - `it reminds once after expiry`: `2026-12-21` → due key `expired|2026-12-21`, title "Road tax expired", body
      "Myvi (WXY 1234): expired on Dec 21, 2026. Renew it and update the date."; `2026-11-22` → expired;
      `2026-11-21` → `[]`.
    - `it says nothing without a date or far ahead`: null → `[]`; `2027-01-22` → `[]`.
    - `it leaves out a missing plate`: no plate → body "Myvi: expires on Jan 21, 2027".
    - `it uses the user's local day`: now `2026-12-21 16:30:00` UTC, expiry `2026-12-22` → d0.
    - `it never reminds of another user's car`.
    - Through the dispatcher (`Notification::fake()`, `fakeVapid()`, device):
        - `it sends only the current stage for a date entered late`: expiry `2026-12-27` → `sentLog()`
          `[[user, 'road_tax', "vehicle:{id}:road_tax", 'd7|2026-12-27']]`.
        - `it sends each stage once and re-arms after renewal`: expiry `2027-01-21`: dispatch → 1, again → 0; travel
          `2027-01-14 02:00:00` → 1 (d7); set `2028-01-21`; travel `2027-01-21 02:00:00` → 0; travel
          `2027-12-22 02:00:00` → 1 with due key `d30|2028-01-21`.
        - `it combines several cars into one reminder`: two cars at `2026-12-29` → one `InboxNotification` with title
          "Road tax needs attention", body "2 cars have road tax expiring soon or expired.", url `/vehicles`.
        - `it reaches the bell of a user without a device`: no device → `InboxNotification` sent, no
          `ReminderNotification`.
    - `NotificationSettingsTest`: `it shows the notification settings` defaults become `service_due`, `road_tax`
      (event, on, null), `weigh_in`, `meal_log`, `weekly_insight`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Vehicles/RoadTaxRemindersTest.php
      tests/Unit/Vehicles/RoadTaxStageTest.php tests/Feature/Reminders/NotificationSettingsTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the enum, the source, the config line and en + ms strings; then update README, CHANGELOG,
      `docs/features/reminders.md` and `docs/features/vehicles.md`.
- [ ] **Step 4: Run** `CI=true composer ci:check`. Expected: exit 0.
- [ ] **Step 5: Commit** `feat: road tax reminders and docs for the reminders upgrade`
