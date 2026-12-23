# Life3000 M6: Reminders Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Web push reminders: a user turns notifications on per device in Settings → Notifications, sends themselves a
test, and gets queued, translated pushes when a car service is due soon or overdue, plus opt-in daily weigh-in and
food-log nudges at a local time they choose. Each push opens the right page. Nothing is sent twice for the same due
event.

**Architecture:** A new `app/Modules/Reminders` module holds the engine: a `ReminderSource` interface, a
`ReminderRegistry` that reads the source classes from `config/reminders.php`, per-user `reminder_preferences` rows keyed
by type, a `sent_reminders` log with a unique key per due event, and a `ReminderDispatcher` run every 15 minutes by
`reminders:dispatch`. For each user with a device it picks the sources that are on and whose local-time window is open,
claims each new reminder with `INSERT … ON CONFLICT DO NOTHING` and queues one `ReminderNotification` (web push through
`laravel-notification-channels/webpush`) in the same transaction. The sources live in the modules that own the data:
`Vehicles/Reminders/ServiceDueReminders`, `Weight/Reminders/WeighInNudge`, `Nutrition/Reminders/MealLogNudge`. A later
medical-checkup module adds a class to `reminders.sources` and touches nothing in the engine. `public/sw.js` gains
`push` and `notificationclick` handlers.

**Tech Stack:** PHP 8.5, Laravel 13.48 (scheduler, queue `database`, notifications, RateLimiter, Prunable), new
dependency `laravel-notification-channels/webpush` ^13.0 (minishlink/web-push ^11; on Laravel ≥ 13.13 it sends through
Laravel's HTTP client, so `Http::fake()` intercepts it), Inertia 3, Vue 3.5 + TS, Wayfinder, Tailwind 4, shadcn-vue,
PostgreSQL, Pest 5, Larastan 7, Pint.

**Spec:** `docs/superpowers/specs/2026-12-21-life3000-design.md` ("PWA + reminders", Settings "notifications", Data model
`push_subscriptions`, Build order 6, Verification "PWA", Goals / Anti-goals; the medical-checkup module comes later and
must reuse Reminders). Rules: `docs/architecture.md`.

## Global Constraints

- Everything in `docs/architecture.md` §5–§6 applies: ownership by relation (another user's id → **404**), one
  FormRequest per write, array rules, readonly DTOs with camelCase props, snake_case form fields, PHPDoc on every class
  and public method, Wayfinder actions (never a hard-coded URL in Vue), `useConfirm()` (SweetAlert2, never `confirm()`),
  `SaveButton`, 44 px targets, WCAG 2.2 AA, light and dark, 390 px and desktop.
- **Forms (M5 lesson):** every new Vue form marks a field with a server error `aria-invalid="true"` and
  `aria-describedby="<id>-error"` (the `InputError` id), and calls `focusFirstError(root)` from
  `resources/js/lib/focusFirstError.ts` on error. A message with no field of its own gets `tabindex="-1"` and
  `data-error-focus`.
- **Send once (M5 lesson):** a "claim once" state change is a conditional write in the same transaction as the write it
  guards, never read-then-write. Here: `sent_reminders` has `unique(user_id, type, subject, due_key)`; a reminder is
  claimed by `insertOrIgnore` (Postgres `ON CONFLICT DO NOTHING`, which does not abort the transaction) and the
  notification is queued inside the same `DB::transaction`. The `database` queue writes its `jobs` row on the default
  connection with `after_commit` false (`config/queue.php`, `DB_QUEUE_CONNECTION` unset), so the claim and the queued job
  commit or roll back together. Do not set `afterCommit` on the notification.
- **Secrets:** `VAPID_PRIVATE_KEY` and the `OLLAMA_*` values never appear in code, docs, tests, logs, command output or
  commits. `.env` is never committed or printed. Key **names** only in `.env.example` (`VAPID_SUBJECT=`,
  `VAPID_PUBLIC_KEY=`, `VAPID_PRIVATE_KEY=`), `README.md` and `docs/features/reminders.md`. Never run
  `webpush:vapid --show`. Keys are generated once, by the controller, with `php artisan webpush:vapid` (writes `.env`).
- **Tests never need real keys or a real push service:** `phpunit.xml` forces `VAPID_SUBJECT`, `VAPID_PUBLIC_KEY`,
  `VAPID_PRIVATE_KEY`, `VAPID_PEM_FILE` to `""` with both `<env … force="true"/>` and `<server …/>` (as M5 does for
  `OLLAMA_*`). Tests that need push "available" call `fakeVapid()`, which makes throwaway keys in memory with
  `Minishlink\WebPush\VAPID::createVapidKeys()` and sets them with `config([...])`; nothing is written to disk.
  `tests/TestCase.php::setUp()` calls `Http::preventStrayRequests()` for every test. Delivery tests use
  `Http::fake(['fcm.googleapis.com/*' => …])`; every other test uses `Notification::fake()`.
- **Push available** = `config('webpush.vapid.public_key')` and `config('webpush.vapid.private_key')` both non-empty
  (`PushSetup::available()`). Without keys the Settings page says so, the subscribe and test endpoints answer 404, and
  `reminders:dispatch` sends nothing and claims nothing (exit 0).
- **Time:** the app clock and the DB session are UTC. New moment columns are plain `timestamp` (`timestamps()`); the
  nudge time is a Postgres `time` column because it is a wall-clock time in the user's own zone (`users.timezone`),
  not a moment. "Today" for a source is the user's local date from the dispatcher's `$localNow`.
- **Windows (config `reminders.*`):** events (service due) only while the user's local time is in
  **09:00 ≤ t < 21:00**; nudges in **[chosen time, chosen time + 120 min)**, capped at 24:00 (no wrap past midnight).
  Nudge times are quarter hours only (`:00`, `:15`, `:30`, `:45`); the dispatcher runs `everyFifteenMinutes()`, so a
  nudge goes out in the run at its exact slot. Every UTC offset in use is a multiple of 15 min.
- **TTL** (push service keeps an undelivered push for): event 86,400 s, nudge 7,200 s, test 600 s; urgency `normal`.
- **Expired devices:** a 404 or 410 from the push service deletes that `push_subscriptions` row (the package's
  `ReportHandler` does this); other failures keep the row and log a warning with the push service **host**, status and
  a reason with URLs removed — never the endpoint path or keys.
- **Push endpoints** are accepted only on `https`, default port, no user info, and a host matching
  `reminders.push_hosts`: `fcm.googleapis.com`, `android.googleapis.com`, `web.push.apple.com`, `*.push.apple.com`,
  `*.push.services.mozilla.com`, `*.notify.windows.com` (blocks the server being used to POST to arbitrary URLs).
  Page props carry `sha256(endpoint)`, never the endpoint.
- **Strings English-first:** every new user-facing string in `lang/en.json` (attribute names and custom messages in
  `lang/en/validation.php`); the same keys in `lang/ms.json` / `lang/ms/validation.php` **with the English text**, keys
  in codepoint order, so `TranslationParityTest` passes. No BM checks in M6.
- Commands need Node 26 first on PATH (`$HOME/Library/Application Support/Herd/config/nvm/versions/node/v26.13.1/bin`)
  and `OBJC_DISABLE_INITIALIZE_FORK_SAFETY=YES` before PHP CLI runs.
- Run `php artisan wayfinder:generate --with-form` after adding routes, before `npm run types:check`.
- Gates per task: `composer lint:check`, `composer types:check`, `php artisan test`; front-end tasks add
  `npm run check`, `npm run types:check`, `npm run build`. Any `.md` you touch: `npx vp check --fix <file>` before
  committing (CI's format check covers Markdown).
- **Browser:** no implementer uses Playwright. Exactly one Playwright pass, in Task 6, run by the controller, one
  session, closed at the end. The controller migrates the local dev database before it.
- **Git:** work on `feat/m6-reminders`. Commit at the end of each task, `<type>: <desc>`, **no AI attribution /
  Co-Authored-By trailer**. Never commit `.env`. Never push; merging into `develop` and the v0.5.0 release happen only
  when Adam says so.

**Decisions (recorded in `docs/features/reminders.md` and architecture §11):**

1. **Every 15 minutes, not daily.** The spec says "daily scheduler"; per-user local nudge times need a finer run.
   Event reminders still go out at most once per due event, in the user's daytime window.
2. **Dedupe key = (user, type, subject, due key).** Service: subject `vehicle:{vehicleId}:service:{serviceTypeId}`,
   due key `"{status}|{dueOn ?? '-'}|{dueKm ?? '-'}"`. Logging the service moves `dueOn` / `dueKm`, so the next due
   event has a new key (re-armed); due soon and overdue are separate events (at most two pushes per cycle). Nudges:
   subject = the type, due key = the user's local date.
3. **Several new reminders of one type in one run → one summary push** ("Car services need attention"), each still
   claimed separately.
4. **Preferences as rows keyed by type** (`reminder_preferences`), defaults from the source when no row exists, so a
   new type needs no migration. Service reminders default **on** (they need a device, which is opt-in); nudges default
   **off** at 07:00 (weigh-in) and 20:00 (food log).
5. **Nudges only when needed:** weigh-in only if no weight entry for the local day; food log only if no meal for the
   local day.
6. **A failed send is not retried:** the reminder stays claimed (the worker runs `--tries=1`); a 404 / 410 removes the
   device.
7. **`sent_reminders` pruned after 365 days** (daily `model:prune`): an overdue service left alone for a year is
   reminded again.
8. **Logging out unsubscribes this browser** (shared phones must not get the last user's reminders); the server row
   then 410s and is removed on the next send.
9. **Subscribe, unsubscribe and test are Inertia form posts**, not new JSON endpoints.
10. **Sources live in the module that owns the data** (`<Module>/Reminders/`) and are listed in
    `config/reminders.php`; the engine imports none of them.
11. **No `pushsubscriptionchange` handling in v1:** a rotated subscription 410s, is removed, and Settings shows "off".

**Open decisions for Adam (the plan uses the recommended default; change before Task 2 if needed):**

1. Event window 09:00–21:00 local — recommended.
2. Defaults: service reminders on, nudges off at 07:00 / 20:00 — recommended.
3. Logging out turns notifications off for that browser — recommended (privacy over convenience).
4. One summary push when several services fall due together — recommended.
5. Test notifications limited to 5 per 10 minutes per user — recommended.
6. Up to 10 devices per user — recommended.

## Review Focus

1. **Local time and the 15-minute run.** A KL user (UTC+8) with a 07:30 weigh-in nudge gets it in the 23:30 UTC run of
   the previous UTC day, keyed by the **local** date; not at 23:15 UTC; not after 09:30 local; a New York user's 07:30
   is 12:30 UTC. → Task 2 `opens nudges at the user local time`; Task 3 `nudges at the chosen local time`.
2. **The same reminder twice** — a second run, two overlapping runs, or a crash between claim and queue → one push; a
   crash rolls the claim back so the next run sends it. → Task 2 `sends a due reminder once`, `skips a reminder another
   run already claimed`, `rolls the claim back when queueing fails`.
3. **A device that is gone** (app uninstalled, permission removed, browser rotated keys: push service 404 / 410) → the
   row is deleted and the user's other devices still get it; a 500 keeps the row and logs host and status only.
   → Task 1 `removes a device the push service reports gone`, `keeps a device after a server error and logs no
   endpoint`.
4. **A forged subscription** — an endpoint on another host (cloud metadata IP, look-alike domain, http, custom port)
   or someone else's device id → 422 / 404, no row, no request. → Task 4 `refuses endpoints outside the push
   services`, `cannot remove another user device`.
5. **Push not possible on this browser or server** — iPhone Safari not installed to the Home Screen, http, blocked
   permission, no VAPID keys → a clear message, never a dead button; nothing is claimed for a user without a device,
   so nothing is lost when they turn it on later. → Task 2 `does nothing without VAPID keys`, `skips users without a
   device`; Task 4 `is not offered without VAPID keys`; Task 6 browser pass.

---

### Task 1: Web push channel, notification and devices table

**Files:**

- Create: `config/reminders.php`, `app/Modules/Reminders/RemindersServiceProvider.php`,
  `app/Modules/Reminders/Data/Reminder.php`, `app/Modules/Reminders/Enums/ReminderKind.php`,
  `app/Modules/Reminders/Notifications/ReminderNotification.php`, `app/Modules/Reminders/Services/PushSetup.php`,
  `app/Modules/Reminders/Listeners/LogPushFailure.php`,
  `database/migrations/2026_12_25_000001_create_push_subscriptions_table.php` and
  `database/migrations/2026_12_25_000002_increase_push_subscriptions_endpoint_length.php` (published from the package,
  renamed), `database/migrations/2026_12_25_000003_add_device_label_to_push_subscriptions_table.php`
- Modify: `composer.json` / `composer.lock`, `bootstrap/providers.php` (add `RemindersServiceProvider`),
  `app/Models/User.php` (`use HasPushSubscriptions`), `.env.example` (three names, empty), `phpunit.xml` (four keys),
  `tests/TestCase.php` (`Http::preventStrayRequests()`), `tests/Pest.php` (`fakeVapid`, `pushDevice`),
  `.github/workflows/tests.yml` (extensions add `gmp` — optional speed-up the library suggests)
- Test: `tests/Feature/Reminders/PushConfigTest.php`, `tests/Feature/Reminders/ReminderNotificationTest.php`,
  `tests/Feature/Reminders/WebPushDeliveryTest.php`, `tests/Unit/Reminders/ReminderTest.php`

**Interfaces:**

- Produces:
    - Install: `composer config allow-plugins.php-http/discovery false` (its plugin only auto-installs PSR packages;
      Laravel 13 supplies the client), then `composer require laravel-notification-channels/webpush:^13.0`, then
      `php artisan vendor:publish --provider="NotificationChannels\WebPush\WebPushServiceProvider" --tag="migrations"`
      and rename the two files as listed. Do not publish the package config; its defaults read `VAPID_*` from env.
    - Table `push_subscriptions` (package: `subscribable` morphs, `endpoint` unique up to
      `PushSubscription::ENDPOINT_MAX_LENGTH`, `public_key`, `auth_token`, `content_encoding`, timestamps) plus
      `device_label` string(60) null.
    - `User` uses `NotificationChannels\WebPush\HasPushSubscriptions` (`pushSubscriptions(): MorphMany`,
      `updatePushSubscription(...)`, `deletePushSubscription(string $endpoint)`); PHPDoc on the class lists the trait.
    - `config/reminders.php`: `sources` (`[]` here; Task 3 fills it), `event_window` `['from' => '09:00', 'until' =>
      '21:00']`, `nudge_window_minutes` 120, `ttl` `['event' => 86400, 'nudge' => 7200, 'test' => 600]`,
      `max_devices` 10, `test_limit` `['attempts' => 5, 'decay_seconds' => 600]`, `log_ttl_days` 365, `push_hosts`
      (the list in Global Constraints), `icon` `'/icons/icon-192.png'`, `badge` `'/icons/badge-96.png'`.
    - `enum ReminderKind: string { Event = 'event'; Nudge = 'nudge' }` with `ttl(): int` (`config("reminders.ttl.{value}")`).
    - `final readonly class Reminder(string $subject, string $dueKey, string $title, string $body, string $url)` —
      the constructor throws `InvalidArgumentException` when `subject` or `dueKey` is longer than 100, `subject` is
      empty, or `url` does not start with `/` or starts with `//` (only same-origin paths).
    - `PushSetup`: `available(): bool`, `publicKey(): ?string` (null when not available).
    - `ReminderNotification(string $type, Reminder $reminder, int $ttl)` — `implements ShouldQueue`, `use Queueable`,
      `public int $tries = 1`, `public int $timeout = 60`; public readonly props `type`, `reminder`, `ttl`;
      `via(): array` → `[WebPushChannel::class]`; `toWebPush(User $notifiable, mixed $notification): WebPushMessage` →
      `title`, `body`, `icon` and `badge` from config, `tag("{$type}:{$reminder->subject}")`, `renotify()`,
      `lang($notifiable->preferredLocale() ?? config('app.locale'))`, `data(['url' => $reminder->url])`,
      `options(['TTL' => $ttl, 'urgency' => 'normal'])`. The text is already translated by whoever built the
      `Reminder`.
    - `LogPushFailure::handle(NotificationFailed $event): void` (`NotificationChannels\WebPush\Events\NotificationFailed`)
      → `Log::warning('Web push failed', ['host' => <endpoint host>, 'status' => <response status or null>, 'expired' =>
      $event->report->isSubscriptionExpired(), 'reason' => <reason with every http(s) URL replaced by "[url]", max 200
      chars>])`.
    - `RemindersServiceProvider::boot()`: `Event::listen(NotificationFailed::class, LogPushFailure::class)`;
      `User::deleted(fn (User $user) => $user->pushSubscriptions()->delete())` (the morph table has no foreign key).
    - `tests/Pest.php`: `fakeVapid(): void` (subject `mailto:tests@example.test`); `pushDevice(User $user, ?string $endpoint = null): PushSubscription` —
      default endpoint `https://fcm.googleapis.com/fcm/send/` + 24 random chars; a real P-256 public key
      (`openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])`, `"\x04".x.y`,
      base64url without padding) and a 16-byte auth secret (base64url), so encryption works; `content_encoding`
      `aes128gcm`; through `$user->updatePushSubscription(...)`.

- [ ] **Step 1: Failing tests**

```php
// tests/Unit/Reminders/ReminderTest.php
it('accepts a same-origin path', /* new Reminder('a', 'k', 'T', 'B', '/vehicles/5') → url '/vehicles/5' */);
it('refuses a link to another site or an oversized key', /* url 'https://evil.test', '//evil.test', 'vehicles' →
    InvalidArgumentException; subject '' and str_repeat('x', 101) → throws; dueKey 101 chars → throws */);

// tests/Feature/Reminders/PushConfigTest.php
it('never has real VAPID keys in tests', /* config('webpush.vapid.public_key') and private_key empty;
    PushSetup::available() false, publicKey() null; after fakeVapid() → true, publicKey() === config value */);
it('deletes the devices of a deleted account', /* pushDevice($a) ×2, pushDevice($b); $a->delete() →
    push_subscriptions for $a 0, $b's 1 */);

// tests/Feature/Reminders/ReminderNotificationTest.php — $user locale 'ms'
it('builds a web push message', /* $n = new ReminderNotification('service_due', new Reminder('vehicle:5:service:1',
    'due_soon|2027-01-10|-', 'Service due soon: Engine oil', 'Myvi: due by Jan 10, 2027', '/vehicles/5'), 86400);
    $n->via($user) === [WebPushChannel::class]; $msg = $n->toWebPush($user, $n); $msg->toArray() has title, body,
    icon '/icons/icon-192.png', badge '/icons/badge-96.png', tag 'service_due:vehicle:5:service:1', renotify true,
    lang 'ms', data ['url' => '/vehicles/5']; $msg->getOptions() === ['TTL' => 86400, 'urgency' => 'normal'];
    $n instanceof ShouldQueue; $n->tries === 1 */);

// tests/Feature/Reminders/WebPushDeliveryTest.php — fakeVapid(); $user; $notification = a ReminderNotification as above
it('sends an encrypted push to every device', /* two pushDevice; Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    $user->notify($notification) (sync queue) → Http::assertSentCount(2); each request: method POST, url = the endpoint,
    header Authorization starts 'vapid t=', header TTL '86400', Content-Encoding 'aes128gcm'; both rows kept */);
it('removes a device the push service reports gone', /* devices A and B; Http::fake([A => 410, B => 201]) → A deleted, B kept;
    the same with 404 */)->with([410, 404]);
it('keeps a device after a server error and logs no endpoint', /* Http::fake 500 body 'boom'; Log::spy() → row kept;
    Log::shouldHaveReceived('warning') once with 'Web push failed' and context host 'fcm.googleapis.com', status 500,
    expired false; json_encode(context) contains neither '/fcm/send/' nor the device's public_key */);
```

- [ ] **Step 2:** `php artisan test --filter='ReminderTest|PushConfig|ReminderNotification|WebPushDelivery'` → FAIL.
- [ ] **Step 3: Implement** install, migrations, config, enum, DTO, `PushSetup`, notification, listener, provider,
      `User` trait, `.env.example`, `phpunit.xml`, `TestCase`, Pest helpers, CI extension. If `Http::fake()` does not
      intercept the push requests, **stop and report BLOCKED** — never let a test reach the network.
- [ ] **Step 4:** run → PASS; `composer lint:check && composer types:check` → clean; full `php artisan test` → PASS
      (a test that now fails on `preventStrayRequests` was reaching the network: fake it, and say so in the report).
- [ ] **Step 5: Commit:** `git commit -m "feat: web push channel with device cleanup and failure logging"`

---

### Task 2: Reminder engine — sources, preferences, send-once log, dispatcher

**Files:**

- Create: `app/Modules/Reminders/Contracts/ReminderSource.php`, `app/Modules/Reminders/Data/ReminderChoice.php`,
  `app/Modules/Reminders/Models/{ReminderPreference,SentReminder}.php`,
  `app/Modules/Reminders/Services/{ReminderRegistry,ReminderPreferences,ReminderLog,ReminderWindow,ReminderDispatcher}.php`,
  `app/Modules/Reminders/Console/DispatchRemindersCommand.php`,
  `database/migrations/2026_12_25_000004_create_reminder_preferences_table.php`,
  `database/migrations/2026_12_25_000005_create_sent_reminders_table.php`,
  `database/factories/{ReminderPreferenceFactory,SentReminderFactory}.php`,
  `tests/Support/{FakeReminderSource,BadTypeReminderSource}.php`
- Modify: `app/Models/User.php` (`reminderPreferences()`, `sentReminders()`), `RemindersServiceProvider` (register the
  command when running in console), `routes/console.php`
- Test: `tests/Unit/Reminders/ReminderWindowTest.php`, `tests/Feature/Reminders/ReminderRegistryTest.php`,
  `tests/Feature/Reminders/ReminderPreferencesTest.php`, `tests/Feature/Reminders/ReminderDispatcherTest.php`

**Interfaces:**

- Consumes: Task 1 `Reminder`, `ReminderKind`, `ReminderNotification`, `PushSetup`, `fakeVapid`, `pushDevice`.
- Produces:
    - `interface ReminderSource` — the extension point; a new reminder type is one class implementing it plus one line
      in `config/reminders.php`:
        - `type(): string` — stable key, `/^[a-z][a-z0-9_]{1,39}$/`, stored in both tables.
        - `kind(): ReminderKind`.
        - `label(): string`, `description(): string` — translated, for Settings.
        - `defaultEnabled(): bool`, `defaultTime(): ?string` — `'HH:MM'` quarter hour for nudges, null for events.
        - `due(User $user, CarbonImmutable $localNow): array` — `@return list<Reminder>`, everything due now that the
          source would remind of (the engine handles windows, preferences and dedupe). Called inside the user's locale.
        - `summary(array $reminders): Reminder` — `@param list<Reminder> $reminders` (≥ 2, all newly claimed); one push
          for them.
    - Table `reminder_preferences`: `id`, `user_id` FK `cascadeOnDelete`, `type` string(40), `enabled` boolean,
      `local_time` time null, timestamps; unique(`user_id`, `type`). `ReminderPreference` model (`#[Fillable]`,
      `#[UseFactory]`, `enabled` bool cast).
    - Table `sent_reminders`: `id`, `user_id` FK `cascadeOnDelete`, `type` string(40), `subject` string(100),
      `due_key` string(100), `created_at` timestamp (`useCurrent`; model `const UPDATED_AT = null`);
      unique(`user_id`, `type`, `subject`, `due_key`) named `sent_reminders_once`; index(`created_at`). `SentReminder`
      is `Prunable`: `created_at` older than `reminders.log_ttl_days` days.
    - `User::reminderPreferences(): HasMany<ReminderPreference, $this>`, `User::sentReminders(): HasMany<SentReminder, $this>`.
    - `ReminderRegistry` (container-built, not a singleton, reads `config('reminders.sources')` when first asked):
      `all(): list<ReminderSource>` in config order, `find(string $type): ?ReminderSource`; throws `LogicException` for
      a class that does not implement `ReminderSource`, a type that fails the pattern, or a duplicate type.
    - `final readonly class ReminderChoice(bool $enabled, ?string $time)`.
    - `ReminderPreferences`: `resolve(User $user): array<string, ReminderChoice>` — one entry per registered type: the
      stored row (`enabled`, and `local_time` as `'HH:MM'`, or the source's default time when the row has none) or, with
      no row, the source defaults; uses the loaded `reminderPreferences` relation when present.
      `save(User $user, array $choices): void` — `@param array<string, array{enabled: bool, time: ?string}>`; one
      transaction, `updateOrCreate` by (`user_id`, `type`) for registered types only; `local_time` = the given time
      for nudges (may be null), always null for events.
    - `ReminderLog::claim(User $user, string $type, string $subject, string $dueKey): bool` —
      `SentReminder::query()->insertOrIgnore([...]) === 1`.
    - `ReminderWindow(string $eventFrom, string $eventUntil, int $nudgeMinutes)` with `static fromConfig(): self` and
      `isOpen(ReminderKind $kind, CarbonImmutable $localNow, ?string $time): bool` — minutes of the local day `m`:
      Event → `from ≤ m < until`; Nudge → `$time !== null` and `t ≤ m < min(t + nudgeMinutes, 1440)`.
    - `ReminderDispatcher::run(CarbonImmutable $now): int` (number of notifications queued) — returns 0 unless
      `PushSetup::available()`. Users with at least one push subscription
      (`User::query()->whereHas('pushSubscriptions')->with('reminderPreferences')->chunkById(100, …)`); per user, in a
      `try`/`catch (Throwable)` that `report()`s and moves on: `$local = $now->setTimezone($user->timezone)`; inside
      `app()->withLocale($user->preferredLocale() ?? config('app.locale'), …)`, for each source in registry order whose
      choice is enabled and whose window is open: `due()`; if any, one `DB::transaction`: claim each, keep the claimed;
      none → nothing; one → `$user->notify(new ReminderNotification($type, $reminder, $kind->ttl()))`; several →
      the same with `$source->summary($claimed)`.
    - `php artisan reminders:dispatch` — prints `Queued {n} reminder notifications.`, or, without keys,
      `Web push is not configured (VAPID keys missing). Nothing sent.`; always exit 0. No names, emails or endpoints in
      output.
    - `routes/console.php`: `Schedule::command('reminders:dispatch')->everyFifteenMinutes()->withoutOverlapping(14)->onOneServer();`
      and the prune line becomes `['--model' => [LlmDraft::class, SentReminder::class]]`.
    - `tests/Support/FakeReminderSource.php` (`Tests\Support\FakeReminderSource`): type `fake`; static, reset in each
      test's `beforeEach`: `$kind` (Event), `$defaultEnabled` (true), `$defaultTime` (null), `$due` (`list<Reminder>`),
      `$failSummary` (false), where `$due` is a `list<Reminder>` or a `Closure(): list<Reminder>` that `due()` calls (so
      `__()` runs inside the user's locale); `label()` returns `__('Engine oil')` (a key that already has a Malay translation, for the
      locale test); `summary()` throws `RuntimeException` when `$failSummary`, else
      `new Reminder('summary', '', count($reminders).' things', 'Body', '/x')`. `BadTypeReminderSource` extends it with
      `type()` → `'Bad-Type'`.

- [ ] **Step 1: Failing tests** (Feature tests: `beforeEach` `config(['reminders.sources' => [FakeReminderSource::class]])`,
      reset the fake, `fakeVapid()`, `Notification::fake()`; `$user` timezone `Asia/Kuala_Lumpur` with `pushDevice($user)`)

```php
// tests/Unit/Reminders/ReminderWindowTest.php — new ReminderWindow('09:00', '21:00', 120); local times in Asia/Kuala_Lumpur
it('opens event reminders in the daytime only', /* 08:59 false, 09:00 true, 20:59 true, 21:00 false, 03:00 false */);
it('opens nudge windows at the chosen time', /* time '07:30': 07:29 false, 07:30 true, 09:29 true, 09:30 false;
    '23:00': 23:59 true, 00:00 false; time null false */);

// ReminderRegistryTest
it('lists sources in config order and finds them by type', /* find('fake') instanceof FakeReminderSource; find('nope') null */);
it('refuses a bad source list', /* [stdClass::class]; [FakeReminderSource::class, FakeReminderSource::class];
    [BadTypeReminderSource::class] → LogicException on all() */);

// ReminderPreferencesTest
it('uses the source defaults without a saved choice', /* resolve → ['fake' => ReminderChoice(true, null)]; with $kind Nudge,
    $defaultEnabled false, $defaultTime '07:00' → ReminderChoice(false, '07:00') */);
it('saves a choice per type', /* Nudge; save(['fake' => ['enabled' => true, 'time' => '07:30'], 'other' => [...]]) → one row,
    enabled true, local_time read back '07:30'; resolve → ReminderChoice(true, '07:30'); saving again updates the same row */);
it('stores no time for an event type', /* Event; save time '07:30' → local_time null */);

// ReminderDispatcherTest — travelTo('2026-12-22 02:00:00') (10:00 in KL)
it('sends a due reminder once', /* $due = [Reminder('a', 'k1', 'Title', 'Body', '/x')]; run(now()) → 1;
    Notification::assertSentToTimes($user, ReminderNotification::class, 1) with type 'fake', reminder->title 'Title', ttl 86400;
    sent_reminders 1 row (user, 'fake', 'a', 'k1'); run again → 0, still 1 sent */);
it('sends again when the due key changes', /* after k1, $due = [Reminder('a', 'k2', …)] → sent 2 times, 2 rows */);
it('skips a reminder another run already claimed', /* SentReminder::factory() (user, 'fake', 'a', 'k1') first → run → 0, nothing sent */);
it('sends one summary for several new reminders', /* $due a, b, c with b already claimed → 1 notification, title '2 things';
    3 rows */);
it('rolls the claim back when queueing fails', /* $due a, b; $failSummary true → run → 0, no exception escapes,
    sent_reminders 0 rows; $failSummary false → run → summary sent, 2 rows */);
it('skips users without a device, with the type off, or outside the window', /* a second user without pushDevice → no rows;
    ReminderPreference enabled false → nothing; travelTo 13:00 UTC (21:00 KL) → nothing; 01:00 UTC (09:00 KL) → sent */);
it('opens nudges at the user local time', /* Nudge, $defaultEnabled true, $defaultTime '07:30'; KL user;
    travelTo('2026-12-21 23:15:00') → nothing; 23:30 → sent; America/New_York user with a device: sent at
    '2026-12-22 12:30:00', not at 12:15 */);
it('keeps going when one user fails', /* user A timezone 'Mars/Base' (updated with DB::table to skip validation), user B fine
    → B sent once, run does not throw */);
it('builds reminders in the user language', /* $due = fn () => [new Reminder('a', 'k1', __('Engine oil'), 'B', '/x')];
    user locale 'ms' → the sent reminder title is trans('Engine oil', [], 'ms'), which is not 'Engine oil' */);
it('does nothing without VAPID keys', /* config webpush.vapid keys '' → run 0, no rows; artisan('reminders:dispatch')
    ->expectsOutputToContain('not configured')->assertExitCode(0) */);
it('runs every fifteen minutes and prunes the log', /* collect(app(Schedule::class)->events()) has a command containing
    'reminders:dispatch' with expression '*/15 * * * *'; the model:prune event's command contains 'SentReminder';
    rows at -366 days and -10 days → artisan('model:prune', ['--model' => [SentReminder::class]]) → only -10 days left */);
```

- [ ] **Step 2:** `php artisan test --filter='ReminderWindow|ReminderRegistry|ReminderPreferences|ReminderDispatcher'` → FAIL.
- [ ] **Step 3: Implement** the interface, DTO, migrations, models, factories, relations, services, command, schedule,
      test sources.
- [ ] **Step 4:** run → PASS; lint, types, full `php artisan test` → clean.
- [ ] **Step 5: Commit:** `git commit -m "feat: reminder engine with local-time windows and send-once log"`

---

### Task 3: Reminder sources — car services due, weigh-in and food-log nudges

**Files:**

- Create: `app/Support/DisplayDate.php`, `app/Modules/Vehicles/Reminders/ServiceDueReminders.php`,
  `app/Modules/Weight/Reminders/WeighInNudge.php`, `app/Modules/Nutrition/Reminders/MealLogNudge.php`
- Modify: `app/Modules/Vehicles/Rules/FitsOdometerHistory.php` (use `DisplayDate::format`, drop its private copy),
  `config/reminders.php` (`sources` = the three classes in this order), `lang/{en,ms}.json`
- Test: `tests/Feature/Support/DisplayDateTest.php` (it needs the translator, so it boots the app),
  `tests/Feature/Vehicles/ServiceDueRemindersTest.php`,
  `tests/Feature/Weight/WeighInNudgeTest.php`, `tests/Feature/Nutrition/MealLogNudgeTest.php` (and the existing
  odometer tests still pass)

**Interfaces:**

- Consumes: Task 2 `ReminderSource`, `ReminderKind`, `Reminder`, `ReminderDispatcher`; `UpcomingServices::forVehicle`
  and `RELATIONS`, `UpcomingServiceData`, `ServiceStatus`; `carWithOil`, `logMeal`, `catalogueType`.
- Produces:
    - `DisplayDate::format(string $ymd): string` — the existing ICU `yMMMd` code moved from `FitsOdometerHistory`
      (current app locale): en `'Dec 1, 2026'`, ms `'1 Dis 2026'`.
    - `ServiceDueReminders` — type `service_due`, Event, label "Car service reminders", description "When a service is
      due within 1,000 km or 30 days, and again if it becomes overdue.", default on, no time. `due()`: the user's
      vehicles with `UpcomingServices::RELATIONS`, `forVehicle($vehicle, $user->today())`, every service with status
      `due_soon` or `overdue` → `Reminder`:
        - subject `vehicle:{vehicleId}:service:{serviceTypeId}`; due key `"{status}|{dueOn ?? '-'}|{dueKm ?? '-'}"`;
          url `route('vehicles.show', $vehicle, absolute: false)`.
        - title "Service due soon: :service" / "Service overdue: :service" (`:service` = the service's display name).
        - body (`:vehicle` = car name, `:date` = `DisplayDate::format(dueOn)`, `:km` = `number_format(dueKm)`):
          due soon with `dueBy` `date` → ":vehicle: due by :date", `km` → ":vehicle: due at :km km"; overdue with
          `remainingKm < 0` → ":vehicle: was due at :km km", else ":vehicle: was due by :date".
        - `summary()`: title "Car services need attention", body ":count services are due soon or overdue.", url the
          car's page when all reminders are for one car (parse the vehicle id from the subject), else
          `route('vehicles.index', absolute: false)`.
    - `WeighInNudge` — type `weigh_in`, Nudge, label "Weigh-in reminder", description "A daily nudge to log your
      weight, only on days you haven't yet.", default off, `'07:00'`. `due()`: none when the user has a weight entry
      on `$localNow->toDateString()`, else `Reminder('weigh_in', <local date>, 'Time to weigh in', 'Log today's weight to
      keep your trend up to date.', '/weight')` (url via `route('weight.index', absolute: false)`). `summary()` returns
      the first.
    - `MealLogNudge` — type `meal_log`, Nudge, label "Food log reminder", description "A daily nudge to log what you
      ate, only on days with nothing logged yet.", default off, `'20:00'`. `due()`: none when a meal has
      `eaten_on` = the local date, else `Reminder('meal_log', <local date>, "Log today's food", 'Nothing is logged for
      today yet. Add your meals in a few taps.', '/food')` (url via `route('food.index', absolute: false)`).
      `summary()` returns the first.

- [ ] **Step 1: Failing tests** (`beforeEach`: `travelTo('2026-12-22 02:00:00')` — 10:00 in KL; users in
      `Asia/Kuala_Lumpur`; sources called as `app(X::class)->due($user, now()->setTimezone($user->timezone))`)

```php
// tests/Feature/Support/DisplayDateTest.php
it('formats a day as the pages do', /* app()->setLocale('en') → format('2026-12-01') 'Dec 1, 2026'; 'ms' → '1 Dis 2026' */);

// ServiceDueRemindersTest
it('reminds of a service due soon by date', /* carWithOil($u, '2026-12-20', 52000, ['2026-07-10', 50000]) → one Reminder:
    subject "vehicle:{$car->id}:service:{$oil->id}", dueKey 'due_soon|2027-01-10|60000', title 'Service due soon: Engine oil',
    body 'Myvi: due by Jan 10, 2027', url "/vehicles/{$car->id}" */);
it('reminds of an overdue service', /* ['2026-05-01', 50000], reading 2026-12-20 52000 → dueKey 'overdue|2026-11-01|60000',
    title 'Service overdue: Engine oil', body 'Myvi: was due by Nov 1, 2026'; ['2026-10-01', 50000] with reading 61000 →
    body 'Myvi: was due at 60,000 km' */);
it('says nothing for services that are fine or have no history', /* ['2026-12-01', 50000] reading 51000 → []; no last oil → [] */);
it('never reminds of another user car', /* B's overdue car → A's due() [] */);
it('summarises several services', /* two reminders for one car → summary url "/vehicles/{id}", title 'Car services need attention',
    body '2 services are due soon or overdue.'; two cars → url '/vehicles' */);
it('re-arms after the service is logged', /* fakeVapid(); Notification::fake(); pushDevice($u); due-soon car →
    app(ReminderDispatcher::class)->run(now()) → 1 sent; run → 0; add a record today 52000 km with engine oil → run → 0;
    travelTo('2027-06-01 02:00:00') (due 2027-06-22, due soon) → run → sent, 2 in total, a second sent_reminders row */);
it('sends overdue after due soon', /* due-soon car sent; travelTo after the due date → overdue sent; 2 notifications */);
it('writes the reminder in the user language', /* user locale 'ms' through the dispatcher → reminder title contains
    trans('Engine oil', [], 'ms') */);

// WeighInNudgeTest
it('nudges when nothing is logged for the local day', /* travelTo('2026-12-21 23:30:00') (07:30 KL on the 22nd) →
    Reminder('weigh_in', '2026-12-22', 'Time to weigh in', …, '/weight') */);
it('stays quiet once today is logged', /* WeightEntry measured_on '2026-12-22' → []; an entry on '2026-12-21' only → nudge */);
it('nudges at the chosen local time', /* fakeVapid(); Notification::fake(); pushDevice; ReminderPreference weigh_in enabled
    07:30; travelTo 23:15 UTC → artisan('reminders:dispatch') → nothing; 23:30 → one ReminderNotification type 'weigh_in';
    23:45 → still one */);

// MealLogNudgeTest
it('nudges when no meal is logged for the local day', /* → Reminder('meal_log', '2026-12-22', "Log today's food", …, '/food') */);
it('stays quiet once a meal is logged today', /* logMeal($u, '2026-12-22', MealType::Breakfast, [['Roti canai', 300]]) → [] */);
```

- [ ] **Step 2:** `php artisan test --filter='DisplayDate|ServiceDueReminders|WeighInNudge|MealLogNudge'` → FAIL.
- [ ] **Step 3: Implement** the three sources, `DisplayDate` (and its use in `FitsOdometerHistory`), config, strings in
      `en.json` and (English) `ms.json`.
- [ ] **Step 4:** run → PASS, plus `--filter='OdometerReading|ServiceRecord|VehicleData'` → PASS; lint, types, full tests → clean.
- [ ] **Step 5: Commit:** `git commit -m "feat: service due reminders and weigh-in and food-log nudges"`

---

### Task 4: Settings → Notifications — devices, reminder choices, test push

**Files:**

- Create: `app/Modules/Reminders/routes.php`,
  `app/Modules/Reminders/Http/Controllers/{NotificationSettingsController,PushDeviceController,TestNotificationController}.php`,
  `app/Modules/Reminders/Http/Requests/{UpdateReminderPreferencesRequest,StorePushDeviceRequest}.php`,
  `app/Modules/Reminders/Rules/PushServiceEndpoint.php`, `app/Modules/Reminders/Services/DeviceLabel.php`,
  `app/Modules/Reminders/Data/{PushDeviceData,ReminderPreferenceData}.php`
- Modify: `lang/{en,ms}.json`, `lang/{en,ms}/validation.php`
- Test: `tests/Unit/Reminders/DeviceLabelTest.php`, `tests/Feature/Reminders/NotificationSettingsTest.php`,
  `tests/Feature/Reminders/PushDeviceTest.php`, `tests/Feature/Reminders/TestNotificationTest.php`

**Interfaces:**

- Consumes: Tasks 1–3 (`PushSetup`, `ReminderRegistry`, `ReminderPreferences`, `ReminderNotification`, `Reminder`,
  `ReminderKind`, the three sources, `fakeVapid`, `pushDevice`).
- Produces:
    - Routes (`web`, `auth`, `verified`; ids `whereNumber`): `notifications.edit` GET `settings/notifications`;
      `notifications.update` PUT `settings/notifications`; `notifications.devices.store` POST
      `settings/notifications/devices`; `notifications.devices.destroy` DELETE
      `settings/notifications/devices/{subscription}`; `notifications.test` POST `settings/notifications/test`. Devices
      are reached through `$request->user()->pushSubscriptions()->findOrFail()` (404). `store` and `test` answer 404
      when `!PushSetup::available()`.
    - `edit` renders `settings/Notifications` with `push: {available: bool, publicKey: string|null}`,
      `devices: list<PushDeviceData>` (newest first), `reminders: list<ReminderPreferenceData>` (registry order),
      `timezone: string`.
    - `PushDeviceData(int $id, string $label, string $endpointHash, string $addedOn)` — `fromSubscription(PushSubscription, User)`:
      label = `device_label` or `__('Unknown browser')`, `endpointHash` = `hash('sha256', endpoint)`, `addedOn` =
      `created_at` in the user's zone, `Y-m-d`.
    - `ReminderPreferenceData(string $type, string $label, string $description, string $kind, bool $enabled, ?string $time)`.
    - `update` (`UpdateReminderPreferencesRequest`): rules built from the registry, per type
      `types.{type}.enabled` `['required', 'boolean']`; for nudges also `types.{type}.time`
      `['nullable', 'required_if_accepted:types.{type}.enabled', 'date_format:H:i', new QuarterHour]` — `QuarterHour`
      is a closure rule in the request (minutes in 00/15/30/45), message "Choose a time on the quarter hour (:00, :15,
      :30 or :45)."; `attributes()` names `types.{type}.time` "time" and `types.{type}.enabled` the source label;
      unknown types are ignored. Calls `ReminderPreferences::save`, flashes toast "Reminders saved.", redirects to
      `notifications.edit`.
    - `store` (`StorePushDeviceRequest`): `endpoint` `['required', 'string', 'max:'.PushSubscription::ENDPOINT_MAX_LENGTH, 'url:https', new PushServiceEndpoint]`;
      `keys.p256dh` `['required', 'string', 'between:80,100', 'regex:/^[A-Za-z0-9_-]+={0,2}$/']`; `keys.auth`
      `['required', 'string', 'between:16,32', same regex]`; `content_encoding` `['nullable', Rule::in(['aesgcm', 'aes128gcm'])]`;
      an `after()` check: when the endpoint is new for this user and they already have `reminders.max_devices` devices →
      error on `endpoint` "You can get notifications on up to :max devices. Remove one first." The controller calls
      `$user->updatePushSubscription(...)` (an endpoint another account held moves to this one — the package deletes
      the old row), sets `device_label` from `DeviceLabel::fromUserAgent($request->userAgent())`, saves; on
      `UniqueConstraintViolationException` (a double tap) it retries `updatePushSubscription` once. Toast
      "Notifications are on for this device." `back()`.
    - `PushServiceEndpoint` (`ValidationRule`): parse with `parse_url`; fail unless scheme `https`, no `port`, no
      `user`/`pass`, and `Str::is(config('reminders.push_hosts'), $host)` — message "This isn't a supported push
      service."
    - `destroy`: deletes the user's row; toast "Notifications are off for that device." `back()`.
    - `test`: refuses with 422 `errors.test` "Turn on notifications on a device first." when the user has no device;
      `RateLimiter::attempt("push-test:{id}", 5, …, 600)` or 422 `errors.test` "You've sent several test
      notifications. Try again in :minutes min."; else
      `$user->notify(new ReminderNotification('test', new Reminder('test', '', __('Notifications are working'), __('This is how Life3000 reminders will look on your devices.'), route('notifications.edit', absolute: false)), (int) config('reminders.ttl.test')))`;
      toast "Test notification sent. It should arrive within a minute." `back()`.
    - `DeviceLabel::fromUserAgent(?string $ua): ?string` — `"{browser} · {platform}"`; browser by first match: `SamsungBrowser` → "Samsung Internet",
      `Edg/`/`EdgA/`/`EdgiOS/` → "Edge", `CriOS/`/`Chrome/` → "Chrome", `FxiOS/`/`Firefox/` → "Firefox", `Safari/` → "Safari";
      platform: `iPhone` → "iPhone", `iPad` → "iPad", `Android` → "Android", `Windows` → "Windows", `Macintosh` →
      "macOS", `Linux` → "Linux"; either unknown → null.
    - Validation strings (en, English placeholder in ms): attributes `endpoint` "device", `keys.p256dh` / `keys.auth`
      "device key", `content_encoding` "encoding".

- [ ] **Step 1: Failing tests** (`beforeEach`: `withoutVite()`; `fakeVapid()` unless stated)

```php
// tests/Unit/Reminders/DeviceLabelTest.php
it('names the browser and platform', /* Android Chrome UA → 'Chrome · Android'; iPhone Safari → 'Safari · iPhone';
    iPhone CriOS → 'Chrome · iPhone'; iPad → 'Safari · iPad'; Mac Safari → 'Safari · macOS'; Windows Edg/ → 'Edge · Windows';
    Linux Firefox → 'Firefox · Linux'; SamsungBrowser Android → 'Samsung Internet · Android'; null, '' and 'curl/8' → null */);

// NotificationSettingsTest
it('shows the notification settings', /* pushDevice($u) → assertInertia component 'settings/Notifications':
    push.available true, push.publicKey = config value; devices.0: id, label, endpointHash hash('sha256', endpoint), addedOn;
    reminders: [service_due event true null, weigh_in nudge false '07:00', meal_log nudge false '20:00'],
    timezone 'Asia/Kuala_Lumpur'; the response body contains neither the endpoint, '/fcm/send/' nor the private key */);
it('says when push is not set up', /* config keys '' → push.available false, publicKey null */);
it('saves reminder choices', /* put types: service_due {enabled: 0}, weigh_in {enabled: 1, time: '07:30'}, meal_log {enabled: 0,
    time: '20:00'} → redirect notifications.edit; rows: service_due false null, weigh_in true '07:30', meal_log false '20:00' */);
it('refuses a time that is not a quarter hour', /* weigh_in enabled with '07:10', '7:30am', '' → errors 'types.weigh_in.time';
    disabled with '' → ok */);
it('ignores unknown types', /* types.foo {enabled: 1} → no 'foo' row, no error */);

// PushDeviceTest
it('turns on a device', /* post store with endpoint 'https://fcm.googleapis.com/fcm/send/abc', keys {p256dh: <87 b64url>,
    auth: <22 b64url>}, content_encoding 'aes128gcm', header User-Agent Android Chrome → redirect back; one row of $u,
    device_label 'Chrome · Android' */);
it('keeps one row when the same device turns on twice', /* post twice → 1 row */);
it('moves a device to the account that turned it on last', /* pushDevice($a, $endpoint); $b posts it → $a 0 rows, $b 1 */);
it('refuses endpoints outside the push services', /* 'https://169.254.169.254/latest/meta-data', 'http://fcm.googleapis.com/fcm/send/x',
    'https://fcm.googleapis.com.evil.test/x', 'https://evil.test/fcm.googleapis.com', 'https://u:p@fcm.googleapis.com/x',
    'https://fcm.googleapis.com:8443/x', 'not a url' → 422 endpoint, no row; 'https://updates.push.services.mozilla.com/wpush/v2/x'
    and 'https://web.push.apple.com/x' → accepted */);
it('refuses malformed keys', /* p256dh 'short', auth with '+/' chars, content_encoding 'gzip' → 422 on those fields */);
it('limits devices', /* config max_devices 2; two devices → a third new endpoint 422 endpoint; re-posting an existing one → ok */);
it('removes a device', /* delete destroy → row gone, redirect back */);
it('cannot remove another user device', /* $b's id → 404, row kept */);
it('is not offered without VAPID keys', /* keys '' → store 404, test 404, no row */);

// TestNotificationTest — Notification::fake()
it('sends a test notification', /* pushDevice; post test → redirect back; assertSentTo($u, ReminderNotification::class,
    type 'test', reminder->url '/settings/notifications', ttl 600) */);
it('asks for a device first', /* no device → errors.test, nothing sent */);
it('limits test notifications', /* 5 posts ok; 6th → errors.test contains 'Try again'; travel 11 min → ok */);
```

- [ ] **Step 2:** `php artisan test --filter='DeviceLabel|NotificationSettings|PushDevice|TestNotification'` → FAIL.
- [ ] **Step 3: Implement** routes, controllers (PHPDoc lists each refusal and its status), requests, rule, DTOs,
      `DeviceLabel`, strings.
- [ ] **Step 4:** run → PASS; `php artisan wayfinder:generate --with-form`; lint, types, full tests → clean.
- [ ] **Step 5: Commit:** `git commit -m "feat: notification settings with devices, reminder times and a test push"`

---

### Task 5: Service worker push, Settings → Notifications page

**Files:**

- Create: `resources/js/types/reminders.ts`, `resources/js/lib/push.ts`, `resources/js/composables/usePushDevice.ts`,
  `resources/js/pages/settings/Notifications.vue`,
  `resources/js/components/reminders/{PushDevicePanel,DeviceList,ReminderChoices}.vue`, `public/icons/badge-96.png`
- Modify: `public/sw.js`, `resources/js/layouts/settings/Layout.vue` (nav item "Notifications" after "Language & time
  zone"), `resources/js/components/UserMenuContent.vue` (logout), `tests/Feature/PwaTest.php`, `lang/en.json`,
  `lang/ms.json`

**Interfaces:**

- Consumes: Task 4 routes (`@/actions/App/Modules/Reminders/Http/Controllers/NotificationSettingsController`,
  `PushDeviceController`, `TestNotificationController`; `@/routes/notifications`) and props.
- Produces:
    - `types/reminders.ts`: `ReminderKind = 'event' | 'nudge'`;
      `ReminderPreference = { type: string; label: string; description: string; kind: ReminderKind; enabled: boolean; time: string | null }`;
      `PushDevice = { id: number; label: string; endpointHash: string; addedOn: string }`;
      `PushSettings = { available: boolean; publicKey: string | null }`.
    - `lib/push.ts`:
        - `pushSupport(): 'supported' | 'insecure' | 'ios-install' | 'unsupported'` — in this order: `!isSecureContext`
          → insecure; iOS / iPadOS (`/iPad|iPhone|iPod/` in the UA, or `MacIntel` with `maxTouchPoints > 1`) and not
          standalone (`matchMedia('(display-mode: standalone)')` / `navigator.standalone`) → ios-install; no
          `serviceWorker`, `PushManager` or `Notification` → unsupported.
        - `urlBase64ToUint8Array(key: string): Uint8Array`; `sha256Hex(text: string): Promise<string>`
          (`crypto.subtle.digest`); `subscriptionPayload(sub: PushSubscription): { endpoint: string; keys: { p256dh: string; auth: string }; content_encoding: 'aes128gcm' | 'aesgcm' }`
          (`aes128gcm` when `PushManager.supportedContentEncodings` includes it).
        - `forgetPushOnThisDevice(): Promise<void>` — `navigator.serviceWorker?.getRegistration()` →
          `pushManager.getSubscription()` → `unsubscribe()`; swallows every error; resolves within 1.5 s.
    - `usePushDevice(push: PushSettings, devices: Ref<PushDevice[]>)` →
      `{ state: Ref<'checking' | 'insecure' | 'ios-install' | 'unsupported' | 'unavailable' | 'denied' | 'off' | 'on'>, busy: Ref<boolean>, thisDeviceId: Ref<number | null>, error: Ref<string | null>, turnOn(): Promise<void>, turnOff(): Promise<void> }`.
      State: support first, then `!push.available` → unavailable, `Notification.permission === 'denied'` → denied,
      else the browser's subscription hashed and matched against `devices` → on (with `thisDeviceId`) or off;
      re-evaluated when `devices` changes. `turnOn()` (called straight from the click, for Safari):
      `Notification.requestPermission()` → denied → state denied; default → error "Notifications weren't allowed.
      Choose Allow when your browser asks."; granted → `navigator.serviceWorker.ready` (10 s limit) → reuse the
      existing subscription unless its `options.applicationServerKey` differs from `publicKey` (then unsubscribe) →
      `pushManager.subscribe({ userVisibleOnly: true, applicationServerKey })` → `router.post(PushDeviceController.store(), subscriptionPayload(sub), { preserveScroll: true })`.
      Any thrown error → "Couldn't turn on notifications on this device. Try again." `turnOff()`:
      `router.delete(PushDeviceController.destroy(thisDeviceId))`, then `sub.unsubscribe()`. `busy` blocks double taps.
    - `public/sw.js` (keep `CACHE`, the install / activate / fetch handlers and their rules unchanged), add:
        - `push`: parse `event.data.json()` in a try (bad or empty payload → `{}`); `showNotification(title || 'Life3000',
          { body, icon: icon || '/icons/icon-192.png', badge: badge || '/icons/badge-96.png', tag, renotify: Boolean(tag && renotify), lang, data: { url } })`
          inside `event.waitUntil`; `url` kept only when it is a string starting with `/` and not `//`, else `/dashboard`.
        - `notificationclick`: `notification.close()`; target = `new URL(data.url || '/dashboard', self.location.origin)`;
          `clients.matchAll({ type: 'window', includeUncontrolled: true })` → a client on exactly that URL → `focus()`;
          else the first same-origin client → `focus()` then `navigate(target)` (fall back to `clients.openWindow` if
          `navigate` rejects); else `clients.openWindow(target)`; all inside `event.waitUntil`.
    - `public/icons/badge-96.png`: 96×96, white Lucide `bell` glyph on transparent (Android status bar badge). Make it
      once with Imagick from the Lucide SVG (ISC licence) in a throwaway script outside the repo; if Imagick cannot
      read SVG, draw the bell with GD. Do not commit the script.

**Screens:**

- **`Notifications.vue`** (`settings/Notifications`, settings layout, breadcrumb "Notifications", `<h1 class="sr-only">`):
    - **`PushDevicePanel`** ("This device"): by state —
        - insecure: "Notifications need a secure (https) connection."
        - ios-install: "On iPhone and iPad, notifications work only in the installed app (iOS 16.4 or later). In
          Safari, tap Share, then Add to Home Screen, open Life3000 from your Home Screen and come back here."
        - unsupported: "This browser can't show notifications. Try Chrome, Edge, Firefox or Safari."
        - unavailable: "Notifications aren't set up on this server yet."
        - denied: "Notifications are blocked for this site. Allow them in your browser's site settings, then reload
          this page."
        - off: "Notifications are off on this device." + Button "Turn on for this device".
        - on: "Notifications are on for this device." + Button (outline) "Turn off for this device".
        - The message sits in a `role="status"` region; `error` shows in an `InputError`-styled `role="alert"` with
          `tabindex="-1"` and `data-error-focus`, focused with `focusFirstError(panel)`. Buttons show a spinner while
          `busy`.
    - **`DeviceList`** ("Your devices"): each device — label, "Added :date" (`formatDate` from `lib/format.ts`), a
      "This device" badge on `thisDeviceId`, a "Remove" ghost button (`aria-label` "Remove :device") with
      `useConfirm({ title: 'Remove this device?', text: 'It will stop getting Life3000 notifications.', confirmText: 'Remove', cancelText: 'Cancel', danger: true })`
      (translated before passing). Empty: "No devices yet." Below: "Send a test notification" (disabled without
      devices; posts `TestNotificationController.store()` with `preserveScroll`), hint "Sent to all your devices.",
      its error under it (`id="test-error"`, `data-error-focus`, focused on error).
    - **`ReminderChoices`** ("Reminders", description "Times are in your time zone (:zone)."): `useForm({ types: {…} })`
      from `reminders`; per type a `Checkbox` with the label (`id="reminder-{type}"`) and the description
      (`aria-describedby`); nudges add a "Time" `Select` (`id="reminder-{type}-time"`, 96 quarter-hour options shown
      with `Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit' })`, value `HH:MM`), disabled while the
      type is off. `form.put(NotificationSettingsController.update.url(), { preserveScroll: true, onError: () => focusFirstError(root) })`
      with `SaveButton` + `useSaveState` + `pulse` as `Preferences.vue`; each field ties its error with
      `aria-invalid` / `aria-describedby="reminder-{type}-time-error"`. When there are no devices: a note "Reminders
      reach you once notifications are on for at least one device."
- **`UserMenuContent.vue`**: `handleLogout` also calls `void forgetPushOnThisDevice()` (no await before the visit).

- [ ] **Step 1:** Extend `tests/Feature/PwaTest.php` (failing first):

```php
it('shows pushes and opens their page', /* sw.js contains "addEventListener('push'", "addEventListener('notificationclick'",
    'showNotification', 'openWindow', '/icons/badge-96.png'; the existing caching assertions unchanged */);
it('ships a monochrome notification badge', /* getimagesize(public_path('icons/badge-96.png')) → [96, 96], mime image/png */);
```

- [ ] **Step 2:** `php artisan test --filter=PwaTest` → FAIL; then sw handlers and badge → PASS.
- [ ] **Step 3:** Types, `lib/push.ts`, `usePushDevice`, components, page, settings nav, logout.
- [ ] **Step 4:** Strings in `lang/en.json` and (English) `ms.json`, sorted: the screen texts above plus "Notifications",
      "This device", "Your devices", "Reminders", "Time", "Remove", "Remove :device", "Added :date", "Unknown browser"
      (if Task 4 did not add it); `php artisan test --filter=TranslationParity` → PASS.
- [ ] **Step 5:** `npm run check && npm run types:check && npm run build` → PASS; full `php artisan test` → PASS.
- [ ] **Step 6: Commit:** `git commit -m "feat: notification settings page and push handling in the service worker"`

---

### Task 6: Docs, full check, browser pass

**Files:**

- Create: `docs/features/reminders.md`, `docs/screenshots/notifications-mobile.png` (controller)
- Modify: `docs/architecture.md`, `README.md`, `CHANGELOG.md`, `docs/features/{vehicles,weight,nutrition}.md` (one
  paragraph each on their reminder source)

**Interfaces:**

- Consumes: everything above. Produces: nothing later tasks use.

- [ ] **Step 1: Docs** (describe what is built, nothing planned):
    - `docs/features/reminders.md`: what users get (devices, test push, service reminders, nudges, where a tap goes);
      the engine (`ReminderSource`, registry from `config/reminders.php`, preferences rows and defaults, windows,
      `sent_reminders` claim in one transaction with the queued job, summary pushes, re-arming, pruning); adding a
      reminder type (the medical-checkup example: one class + one config line); config keys (names only:
      `VAPID_SUBJECT`, `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`) and `config/reminders.php` values; tables
      (`push_subscriptions` + `device_label`, `reminder_preferences`, `sent_reminders`); security (allowed push hosts,
      hashed endpoints in props, logout unsubscribes, no endpoint in logs); the eleven decisions above; local setup
      (`php artisan webpush:vapid` once — it writes `.env`, keys must never change; `VAPID_SUBJECT=mailto:…` is
      required by Apple; push needs https — `herd secure life3000`; `composer dev` runs the queue listener but not the
      scheduler: `php artisan schedule:work` or `php artisan reminders:dispatch`); tests (`fakeVapid`, `pushDevice`,
      `Http::preventStrayRequests`); known limits (iOS only as an installed PWA on 16.4+; no
      `pushsubscriptionchange`; a failed send is not retried; strings in BM pending); the manual device test from
      Step 5.
    - `architecture.md`: §1 note the push path (worker → push service → `sw.js`); §2 tree adds `Reminders/` and the
      `<Module>/Reminders/` source folders; §3 one line on `Reminders/` inside a module; §7 rows "Reminders" and "Web
      push"; §10 M6 becomes built (engine, sources, windows, dedupe); §11 rows: "Reminder sources listed in config",
      "Send once by a unique due key claimed with the queued job", "A 15-minute dispatcher with local-time windows",
      "Reminder preferences as rows by type", "Push endpoints limited to known push services", "Logout unsubscribes
      this browser".
    - README: Features row "Reminders"; About and Roadmap M6 → done; Configuration rows `VAPID_*`; Getting started:
      `php artisan webpush:vapid` after `key:generate`; Deployment: generate the keys once per environment and keep
      them, `VAPID_SUBJECT`, the worker `php artisan queue:work --tries=1 --timeout=85` (now also sends pushes) and the
      scheduler `php artisan schedule:run` every minute (prunes drafts and the reminder log daily, sends reminders every
      15 minutes); Documentation table row for `reminders.md`.
    - CHANGELOG `[Unreleased]`: a "Milestone M6 (Reminders)" note and Added entries (device notifications with a test
      push, car service reminders, weigh-in and food-log nudges, tapping opens the page, logout turns them off for that
      browser), kept beside the M5 entries.
    - `npx vp check --fix` on every changed `.md`.
- [ ] **Step 2: Full verification (implementer):** `composer ci:check && npm run build` → all green. Commit:
      `git commit -m "docs: reminders feature, setup and production checklist"`. **Stop here; the implementer does not
      open a browser.**
- [ ] **Step 3: Browser pass (controller only, one Playwright session; reuse an open one, never a second).**
    - Prepare (never print `.env`): `php artisan migrate`; `php artisan webpush:vapid` (only if
      `php artisan tinker --execute="echo config('webpush.vapid.public_key') ? 'set' : 'missing';"` says `missing`);
      `php artisan config:clear`; make sure **no queue worker runs** (`pgrep -fl "queue:(work|listen)"` → stop it or
      ask Adam), so nothing reaches a real push service. If `https://life3000.test` does not answer, ask Adam before
      running `herd secure life3000`.
    - **http** (`http://life3000.test/settings/notifications`, 390 px, light): the insecure message, no dead button;
      Reminders: tick "Weigh-in reminder", pick 07:30, Save → saved state + toast; reload keeps it. Force a server error:
      in `browser_run_code_unsafe`, `page.route('**/settings/notifications', …)` rewriting the PUT body's
      `types.weigh_in.time` to `07:10` → the message under Time, focus on the Time trigger, `aria-invalid="true"` and
      `aria-describedby="reminder-weigh_in-time-error"`; `page.unroute`.
    - **https** (`https://life3000.test/settings/notifications`, 390 px and 1280 px, light and dark), each case on a
      fresh page with an init script (`page.addInitScript`) and `page.context()` permissions:
        - default permission → "off" + "Turn on for this device".
        - `Notification.permission` stubbed `'denied'` → the blocked message.
        - `navigator.userAgent` stubbed to an iPhone Safari UA and `window.PushManager` deleted → the Home Screen text.
        - `grantPermissions(['notifications'])` and `PushManager.prototype.subscribe` / `getSubscription` stubbed to a
          fake subscription (endpoint `https://fcm.googleapis.com/fcm/send/playwright-fake`, real-looking base64url
          keys, `unsubscribe()` records a call) → Turn on → "on", the device listed with "This device"; "Send a test
          notification" → toast; `php artisan tinker --execute="echo DB::table('jobs')->where('payload', 'like', '%ReminderNotification%')->count();"`
          → ≥ 1, then `php artisan queue:clear`; six quick test sends → the limit message, focused; Remove → SweetAlert2
          confirm (keyboard: Tab reaches Cancel and Remove) → device gone; Turn on again, then log out → the stub
          recorded `unsubscribe()`.
        - Keyboard only: every control reachable, visible focus, 44 px targets at 390 px; contrast in dark.
    - `php artisan reminders:dispatch` → "Queued 0 reminder notifications." (no devices left).
    - Screenshot `docs/screenshots/notifications-mobile.png` (390 px, light, the "on" state with one device and the
      Reminders form). `browser_close`. Clean up: `php artisan queue:clear`; delete any leftover
      `playwright-fake` row (`php artisan tinker --execute="NotificationChannels\WebPush\PushSubscription::where('endpoint', 'like', '%playwright-fake%')->delete();"`).
      Keep the VAPID keys in `.env` (they must stay stable).
- [ ] **Step 4: Commit (controller):** `git add docs/screenshots/notifications-mobile.png && git commit -m "docs: notifications settings screenshot"`
- [ ] **Step 5: Real-device test (Adam, manual; headless Chromium cannot make a real subscription).**
    1. In `.env`, set `VAPID_SUBJECT=mailto:<your email>` (Apple refuses pushes without a valid subject), then
       `php artisan config:clear`.
    2. Expose the app over public HTTPS: `herd share` (gives an `https://…` URL; phones don't trust `herd secure`'s
       local certificate and can't resolve `.test`). Keep `composer dev` running (queue listener) and run
       `php artisan schedule:work` in another terminal.
    3. **Android, Chrome:** open the share URL, sign in, Settings → Notifications → "Turn on for this device" → Allow →
       "Send a test notification" → it arrives within a minute → tapping it opens Settings → Notifications in the app.
    4. **iPhone, iOS 16.4+:** open the URL in Safari → the page explains the Home Screen step → Share → Add to Home
       Screen → open Life3000 from the Home Screen → sign in → Turn on → Allow → test push arrives → tapping opens the app.
    5. Nudge: tick "Weigh-in reminder", set the next quarter hour, Save, don't log a weight → the push arrives at that
       time on both phones; tapping opens Weight; no second push that day.
    6. Service: a car with a service due within 30 days, between 09:00 and 21:00 → within 15 minutes "Service due soon:
       …" arrives once; log the service → no more for it.
    7. Gone device: remove Life3000's notification permission on one phone (or delete the Home Screen app), send a
       test → after a reload, that device has left the list.
    8. Stop `herd share`. Devices subscribed through a share URL stop working when the URL changes; they are removed on
       their next failed send.

---

## Execution order

Tasks 1 → 2 → 3 → 4 → 5 → 6, sequential: each consumes the previous task's classes, routes or props, and Tasks 3–5
all touch the lang files. Task 3 (sources) and Task 4 (settings HTTP) do not depend on each other's code, but Task 4's
props test expects the three registered sources, so keep 3 before 4. Steps 3–4 of Task 6 are the controller's; Step 5
is Adam's; the implementer stops after Step 2.

## Next plans (not in this one)

M7 Insights + chat (`GenerateWeeklyInsight`, `AnswerChat`; a weekly-insight push can be a fourth `ReminderSource`) ·
medical-checkup module (its due checkups as a `ReminderSource` of kind Event) · a BM translation pass for the M5 and
M6 strings · `pushsubscriptionchange` re-subscribe in `sw.js`.
