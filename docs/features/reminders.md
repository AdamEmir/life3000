# Reminders

Reminders (M6, upgraded): car service, road tax and weekly insight reminders land in an in-app list (the bell) and, with
push on, on the user's devices; optional weigh-in, food-log and water nudges are push only. Quiet hours keep all of them quiet.
Module: `app/Modules/Reminders`; page: `resources/js/pages/settings/Notifications.vue`
(Settings → Notifications). Related: [Vehicles](vehicles.md) · [Weight](weight.md) · [Nutrition](nutrition.md).

## What users get

![Settings → Notifications on a phone: this device on, the device list and the reminder choices](../screenshots/notifications-mobile.png)

- **Devices.** "Turn on for this device" asks the browser for permission and registers it. The page lists the account's
  devices (newest first) with a short name such as "Chrome · Android" and the date added; this browser's own device is
  marked "This device". Remove asks for confirmation (SweetAlert2). Up to 10 devices per account.
- **Quiet hours** (default 22:00 to 07:00, own time zone). A "Quiet hours" card above "Reminders" in Settings →
  Notifications sets the start and end (quarter hours) or turns them off. Nothing is sent inside them; an event that
  falls due then goes out on the first run after they end. Start and end must differ and the span is at most 20 hours
  (`quiet_max_minutes`). A nudge set inside quiet hours (a 22:30 meal reminder, a 05:00 weigh-in) is never sent until quiet hours or the nudge time change; Settings shows a note under it. The test notification ignores quiet hours.
- **Bell and Notifications page.** The header bell shows the unread count ("9+" above nine) and opens `/inbox`: every
  event reminder sent from now on, newest first, "Today" and "Earlier" by the user's own day, 20 per page, kept 90
  days. Opening the page marks everything read (items on that visit still show as new). Each item links to its page
  (the car, Insights); a stored link that is not a same-site path is shown without a link. It works with no device.
  Nudges and the test push never appear in it.
- **Test notification.** "Send a test notification" pushes to all of the account's devices. Limited to 5 per 10
  minutes per user; beyond that the page shows a message under the button.
- **Road tax reminders** (default on). One push and bell item 30 days before a car's road tax expires, 7 days before
  (and "tomorrow"), on the day, and once after it lapses (up to 30 days). A date entered late sends only its current
  stage; renewing (a new date) re-arms every stage. See [Vehicles](vehicles.md).
- **Car service reminders** (default on). One push when a service becomes due soon (within 1,000 km or 30 days) and
  another if it becomes overdue. Logging the service re-arms the reminder for the next due date.
- **Weekly insight** (default on). One push when this week's insight is ready ("Your weekly insight is ready"); it
  opens Insights. The text is fixed and never contains the insight itself (a lock screen is readable by anyone). See
  [Insights](insights.md).
- **Weigh-in reminder** (default off, 07:00) and **Food log reminder** (default off, 20:00). A daily nudge at the time
  the user picks (on a quarter hour), sent only on days without a weight entry or any meal. Choices are saved with
  Save in the Reminders form.
- **Water reminder** (default off, 15:00). A daily nudge sent only when the day's water is under half the daily goal. Push
  only (never in the bell) and, like the other nudges, one set inside quiet hours is never sent (Settings shows a note). It opens Today. See [Water](water.md).
- **Tapping a notification** opens the right page: the car for a service or road tax, Weight, Food, or Settings → Notifications
  for the test. A summary push opens the car when all services belong to one car, else the car list.
- **Logging out** turns notifications off for that browser, so the next person on a shared phone gets nothing meant
  for the previous account.
- Push is hidden or explained when it cannot work: no VAPID keys (the endpoints answer 404), an insecure `http` page,
  a blocked permission, or an iPhone outside the installed Home Screen app.

## How it works

```
 schedule (every 15 min) → reminders:dispatch → ReminderDispatcher
   for each active user: local time → enabled? outside quiet hours? nudge window? → source->due()
   → transaction { claim rows in sent_reminders
                   → events: InboxNotification (bell row, written now)
                   → user has a device and VAPID set: queue ReminderNotification }
 bell: header badge → /inbox page
 queue worker → WebPushChannel → push service → sw.js → notification → tap → page
```

- **`ReminderSource`** (`Contracts/ReminderSource.php`) is one reminder type. It has a stable `type()` key
  (`/^[a-z][a-z0-9_]{1,39}$/`), a `kind()` (`Event` or `Nudge`), a translated label and description, its defaults
  (`defaultEnabled()`, `defaultTime()`), `due(User, localNow)` returning `Reminder` objects, and `summary()` for several
  at once. Sources live in the module that owns the data (`<Module>/Reminders/`); the engine imports none of them.
- **Sources** (`config/reminders.php`): `ServiceDueReminders`, `RoadTaxReminders` (an Event, type `road_tax`, subject
  `vehicle:{id}:road_tax`, due key `"{stage}|{expiry date}"`, stages `d30`, `d7`, `d0`, `expired`; several cars in one
  run become one "Road tax needs attention" summary that opens the car list), `WeighInNudge`, `MealLogNudge` and, from
  M7, `WeeklyInsightReady` (an Event, type `weekly_insight`, subject `insight:{id}`, due key the week's Monday, only for
  an insight that became ready within `insights.push_within_days` days; several fresh ones are announced as one).
- **Registry.** `ReminderRegistry` builds the sources listed in `config/reminders.php` (`sources`, in Settings order)
  and checks them: each class must implement `ReminderSource`, every type key must be well formed and unique,
  otherwise it throws a `LogicException`.
- **Preferences.** `reminder_preferences` holds one row per user and type (`enabled`, `local_time`). With no row the
  source's defaults apply, so a new type needs no migration. Events never store a time.
- **Quiet hours** (`ReminderWindow`, in the user's own time zone). `users.quiet_from` / `quiet_until` (both null =
  off; start inclusive, end exclusive, across midnight when the end is earlier). Events go out at any time outside
  them; nothing is queued, the dispatcher claims only when it sends, so a reminder due in quiet hours goes out on the
  first run after. A nudge goes out from its chosen time for 120 minutes, never past midnight, minus quiet hours (a
  nudge whose whole window is quiet is never sent; Settings notes it). Reminders are keyed by the
  user's local date, so a Kuala Lumpur 07:30 nudge goes out in the 23:30 UTC run of the previous UTC day.
- **Send once.** A reminder is identified by (user, type, subject, due key). `ReminderLog::claim()` is one
  `INSERT … ON CONFLICT DO NOTHING` on the unique `sent_reminders_once` key, so two overlapping runs cannot both win.
  Claiming and queueing the notification share one database transaction (the database queue writes its job on the
  same connection with `after_commit` off), so a crash between them rolls both back and the next run sends it.
- **Bell storage and send-once.** Events are also written to Laravel's `notifications` table by `InboxNotification`
  (`notifyNow`, database channel only, type = the reminder type, data = subject, title, body, url). The bell row is
  written inside the same transaction as the claim, so it appears once per due state and never without the claim. It
  is delivered whether or not the user has a device or VAPID keys; push is queued only with both. Nudges get no bell
  row. Disabled users (`disabled_at` set) are skipped entirely: no push, no bell row.
- **Summaries.** When one run claims several reminders of one type, the source's `summary()` makes one notification
  ("Car services need attention", "Road tax needs attention"), in the bell and as the push; each reminder is still
  claimed separately.
- **Re-arming.** The service due key is `"{status}|{dueOn}|{dueKm}"` (subject `vehicle:{id}:service:{typeId}`).
  Logging the service moves the due date and km, so the next due event has a new key. Due soon and overdue are
  separate events, so a cycle sends at most two pushes. A nudge's subject is its type and its due key is the local date.
- **Failures.** Each user and each source runs in its own try/catch in the dispatcher: a failing source is reported
  and the others still send. A failed send is not retried (the worker runs `--tries=1`): the reminder stays claimed.
  A 404 / 410 from the push service deletes that device; other failures keep it and are logged without the endpoint.
- **Pruning.** `sent_reminders` rows are pruned after `log_ttl_days` (365) and bell items after `inbox_ttl_days` (90)
  by the daily `model:prune`, so an overdue service left alone for a year is reminded again.
- **Bell safety.** The page reads only `$user->notifications()`. A stored link is shown only when it is a same-site
  path (single leading `/`, no `//`, `/\` or whitespace/control characters). Deleting a car removes its bell items
  (subject `vehicle:{id}:…` or link `/vehicles/{id}`, never another car whose id starts the same).
- **Badge freshness.** The unread count is a shared Inertia prop. Opening the inbox marks items read, so the prefetch
  cache is flushed on landing there (`shouldFlushPrefetch`), or a cached page would bring the old badge back.
- **Commands.** `php artisan reminders:dispatch` prints "Sent N reminder notifications." Without VAPID
  keys it first warns "Web push is not configured (VAPID keys missing). Reminders go to the in-app list only." and
  still claims events and writes their bell rows (nudges, which are push only, are skipped). It fails (non-zero, a `LogicException`) when `reminders.sources` is
  misconfigured, once per run rather than once per user.

## Adding a reminder type

One class plus one config line. Example: a medical checkup that reminds a day before it is due.

```php
// app/Modules/Checkups/Reminders/CheckupDueReminders.php
class CheckupDueReminders implements ReminderSource
{
    public function type(): string { return 'checkup_due'; }

    public function kind(): ReminderKind { return ReminderKind::Event; }

    public function label(): string { return __('Checkup reminders'); }

    public function description(): string { return __('A day before a checkup is due.'); }

    public function defaultEnabled(): bool { return true; }

    public function defaultTime(): ?string { return null; }

    public function due(User $user, CarbonImmutable $localNow): array
    {
        // one Reminder per due checkup: subject "checkup:{id}", due key = its due date
    }

    public function summary(array $reminders): Reminder { /* one push for several */ }
}
```

```php
// config/reminders.php
'sources' => [
    ServiceDueReminders::class,
    RoadTaxReminders::class,
    WeighInNudge::class,
    MealLogNudge::class,
    WeeklyInsightReady::class,
    CheckupDueReminders::class,
],
```

Settings, preferences, quiet hours, the bell, send-once, summaries and the push itself need no change. Add the strings to
`lang/en.json` and `lang/ms.json`.

## Configuration

Environment keys (names only; never commit values):

| Key                 | Purpose                                                                                   |
| ------------------- | ----------------------------------------------------------------------------------------- |
| `VAPID_SUBJECT`     | `mailto:` address (or URL) that identifies the sender to push services; Apple requires it |
| `VAPID_PUBLIC_KEY`  | Public key the browser subscribes with                                                    |
| `VAPID_PRIVATE_KEY` | Private key that signs each push; never leaves the server                                 |

`config/reminders.php`:

| Key                    | Value                                                                                                            |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `sources`              | `ServiceDueReminders`, `RoadTaxReminders`, `WeighInNudge`, `MealLogNudge`, `WeeklyInsightReady` (Settings order) |
| `quiet_max_minutes`    | `1200`: longest quiet-hours span a user may set (20 hours)                                                       |
| `nudge_window_minutes` | `120`                                                                                                            |
| `ttl`                  | Seconds a push service keeps an undelivered push: event 86400, nudge 7200, test 600                              |
| `max_devices`          | `10`                                                                                                             |
| `test_limit`           | 5 attempts per 600 seconds                                                                                       |
| `log_ttl_days`         | `365`                                                                                                            |
| `inbox_ttl_days`       | `90`: days a bell item is kept                                                                                   |
| `inbox_per_page`       | `20`: bell items per page                                                                                        |
| `push_hosts`           | Allowed push service hosts (below)                                                                               |
| `icon`, `badge`        | `/icons/icon-192.png`, `/icons/badge-96.png`                                                                     |

## Data

| Table                             | Holds                                                                                                                                                                        |
| --------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `push_subscriptions`              | One row per device (the `laravel-notification-channels/webpush` table, morph to the user): endpoint (unique, up to the package's max length), keys, encoding, `device_label` |
| `reminder_preferences`            | `user_id`, `type`, `enabled`, `local_time` (nullable); unique `(user_id, type)`; cascades with the user                                                                      |
| `users.quiet_from`, `quiet_until` | Quiet hours, local wall-clock `time`; default 22:00 and 07:00; both null = off                                                                                               |
| `notifications`                   | The bell (Laravel database notifications, `2026_12_29_000002`): uuid `id`, `type` (reminder type), `notifiable_*` (user, cascade), jsonb `data`, `read_at`, timestamps       |
| `sent_reminders`                  | The send-once log: `user_id`, `type`, `subject`, `due_key`, `created_at`; unique `sent_reminders_once` on the four; cascades with the user                                   |

Migrations `2026_12_29_000001` (quiet hours on `users`; existing users get 22:00 to 07:00) and `000002`
(`notifications`). Earlier, `2026_12_26_000001` to `000005`: create `push_subscriptions`, lengthen its endpoint, add `device_label`,
create `reminder_preferences`, create `sent_reminders`. `push_subscriptions` has no foreign key (it is a morph table),
so a listener on `User::deleted` removes a deleted account's devices.

## Security

- **Allowed push hosts.** The subscribe endpoint accepts only an `https` URL on a known push service
  (`reminders.push_hosts`: Google FCM, Apple, Mozilla, Windows). It refuses a custom port (also an empty one),
  user-info, backslashes, malformed hostnames and any other host, so the server cannot be made to POST to arbitrary
  addresses (cloud metadata IPs, look-alike domains, `http`). Keys must be base64url of the right length, and the
  encoding `aes128gcm` or `aesgcm`.
- **No VAPID keys, no push.** With no keys the subscribe, test and dispatch paths do nothing and the subscribe and
  test endpoints answer 404 (subscribe before validating, so a malformed payload reveals nothing).
- **Hashed endpoints in props.** Settings receives each device's `sha256` of its endpoint, only to recognise this
  browser's own device in the page. The endpoint and keys are never sent to a page.
- **Ownership.** Devices are reached through the user (`$user->pushSubscriptions()->findOrFail()`); another user's
  device is a 404. An endpoint another account held moves to the account that re-registers it.
- **Logout unsubscribes** this browser (bounded to 1.5 s, never blocks logout).
- **No endpoint in logs.** A failed push logs the push service host, HTTP status, whether the subscription expired and
  a scrubbed reason with URLs replaced; never the path, keys or user.
- **Same-origin links.** The service worker resolves a notification's link (from the payload's `data.url`) and only
  follows it when it stays on the app's own origin; anything else opens `/dashboard`. Backslashes and tab tricks such
  as `/\evil.com` resolve to another host and are refused.

## Decisions

1. **Every 15 minutes, not daily.** Per-user local nudge times need a finer run; events still go out once per due
   event, outside the user's quiet hours.
2. **Dedupe key is (user, type, subject, due key)**, so a changed due state re-arms the reminder.
3. **Several new reminders of one type in one run become one summary push**, each still claimed separately.
4. **Preferences are rows by type**, with defaults from the source: event reminders on (they always reach the bell),
   nudges off at 07:00 and 20:00.
5. **Nudges only when needed:** no weigh-in if a weight is logged for the local day; no food nudge if a meal is.
6. **A failed send is not retried.** The reminder stays claimed; a 404 / 410 removes the device.
7. **`sent_reminders` is pruned after 365 days.**
8. **Logging out unsubscribes this browser.** The server row then answers 410 and is removed on the next send.
9. **Subscribe, unsubscribe and test are Inertia form posts**, not JSON endpoints.
10. **Sources live in the module that owns the data** and are listed in `config/reminders.php`.
11. **No `pushsubscriptionchange` handling in v1.** A rotated subscription answers 410, is removed and Settings shows
    "off".

## Local setup

1. Generate the VAPID keys once: `php artisan webpush:vapid`. It writes them to `.env`. Never change them afterwards:
   every device registered with the old key stops working.
2. Set `VAPID_SUBJECT=mailto:<your email>` in `.env`. Apple refuses pushes without a valid subject.
3. Push needs a secure context, so use `https` (`herd secure life3000`) and set `APP_URL` to `https://`.
4. **The service worker registers only in production builds.** Under `npm run dev` / `composer dev` it does not
   register, so "Turn on for this device" cannot work: it times out and asks you to reload. To try push locally, run
   `npm run build` and use that build.
5. `composer dev` runs the queue listener (it sends the pushes) but not the scheduler. Run `php artisan schedule:work`
   in another terminal, or `php artisan reminders:dispatch` for one pass.

Without VAPID keys the page says push is not available and every push path is inert.

## Tests

- `tests/Pest.php` helpers: `fakeVapid()` gives the app a throwaway VAPID key pair so pushes can be signed;
  `pushDevice($user, $endpoint = null)` registers a device with a real P-256 key and auth secret so encryption works.
- `tests/TestCase.php` calls `Http::preventStrayRequests()`, so a test that would reach a real push service fails. It
  also disables Inertia SSR in `setUp`: with stray requests prevented, an SSR call to the Vite dev server would count
  as stray.
- Feature tests in `tests/Feature/Reminders/` (settings, quiet hours, devices, test notification, dispatcher, bell
  delivery and page, registry, preferences, notification payload, push delivery and config); unit tests in
  `tests/Unit/Reminders/` (window, reminder, device label). Each source has its own test next to its module's tests
  (`ServiceDueRemindersTest`, `RoadTaxRemindersTest`, `RoadTaxStageTest`, `WeighInNudgeTest`, `MealLogNudgeTest`).
  Time-dependent tests freeze it with `travelTo`.

## Known limits

- iOS only works for an installed Home Screen app on iOS / iPadOS 16.4 or later; in Safari the page explains the step.
- No `pushsubscriptionchange` handling: if a browser rotates its subscription the device is dropped on the next send
  and the user turns notifications on again.
- A failed send is not retried.
- The bell shows only events sent after this release, and has no per-item read state or delete; a tapped push leaves
  its bell item unread until the page is opened. It refreshes on the next page visit, not live.
- Bell text is stored as sent, in the user's language at that moment.
- First run after the upgrade: users without a device get one batch of already-due event reminders in the bell (one
  summary per type); users with a device were sent those before (if the server already had VAPID keys; the old command claimed nothing
  without them), so their bell starts empty.
- Quiet hours are wall-clock and follow the user's time zone; there are none per reminder type.
- Strings are English and Bahasa Melayu.
- Devices registered through a temporary share URL stop working when the URL changes; they are removed on their next
  failed send.

## Manual device test (still to do)

Not done yet: real push setup is deliberately deferred while the app runs on the dev environment (no `VAPID_SUBJECT`,
no `herd secure`, no phone test). Headless Chromium cannot make a real subscription, so this needs a real phone.

1. In `.env` set `VAPID_SUBJECT=mailto:<your email>`, then `php artisan config:clear`.
2. Expose the app over public HTTPS with `herd share` (phones don't trust `herd secure`'s certificate and can't
   resolve `.test`). Use a production build (`npm run build`), keep the queue listener running and run
   `php artisan schedule:work` in another terminal.
3. **Android, Chrome:** open the share URL, sign in, Settings → Notifications → "Turn on for this device" → Allow →
   "Send a test notification" → it arrives within a minute → tapping it opens Settings → Notifications.
4. **iPhone, iOS 16.4+:** open the URL in Safari → the page explains the Home Screen step → Share → Add to Home Screen
   → open Life3000 from the Home Screen → sign in → Turn on → Allow → the test arrives → tapping opens the app.
5. **Nudge:** tick "Weigh-in reminder", set the next quarter hour, Save, don't log a weight → the push arrives at that
   time on both phones; tapping opens Weight; no second push that day.
6. **Service:** a car with a service due within 30 days, outside quiet hours → within 15 minutes "Service due
   soon: …" arrives once; log the service → no more for it.
7. **Gone device:** remove Life3000's notification permission on one phone (or delete the Home Screen app), send a
   test → after a reload that device has left the list.
8. Stop `herd share`.

## Production checklist

- Generate the VAPID keys once per environment with `php artisan webpush:vapid` and keep them; set `VAPID_SUBJECT`.
- Serve over HTTPS and deploy a production build (the service worker registers only there).
- Keep `QUEUE_CONNECTION=database` with `DB_QUEUE_CONNECTION` unset: the send-once claim and the queued push job share
  one transaction. With Redis or SQS a crash between the push and the commit could send a reminder twice.
- Run the queue worker `php artisan queue:work --tries=1 --timeout=170` (it also sends the pushes) and the scheduler
  `php artisan schedule:run` every minute (reminders every 15 minutes, pruning daily).
