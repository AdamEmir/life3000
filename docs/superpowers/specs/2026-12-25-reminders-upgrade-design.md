# Reminders upgrade: quiet hours, in-app notification list (bell), road tax expiry

Date: 2026-12-25. Size: medium (three linked parts, one engine). Second batch of the feature roadmap (after quick
wins; later batches: food, body). Draft: `.superpowers/sdd/designs/reminders-upgrade-draft.md`; this spec applies
Adam's decisions to it and wins where they differ.

## Why

Reminders today only reach a user who has turned on push on a device, and only between a fixed 09:00 and 21:00 that
nobody can change. A user without push (an iPhone outside the installed app, push blocked, VAPID keys missing on
staging) gets nothing and cannot see what they missed. And the one renewal every Malaysian driver must not miss, the
road tax, has no place in the app (driving with expired road tax risks a JPJ fine). This batch makes reminders dependable (a list in the app that always works), respectful (quiet hours the
user controls) and adds the road tax date per car.

## Adam's decisions (2026-12-25, verbatim)

> - Quiet hours REPLACE the fixed 09:00–21:00 window; on by default 22:00–07:00; per-user change/off.
> - Road tax ONLY (no insurance) — one road tax expiry date per car.
> - Reminders at 30 days, 7 days, on the day, and once after expiry.
> - Bell holds events only (service due, road tax expiry, insight ready); daily nudges stay push-only.

## Goals

- **Quiet hours.** Every user has quiet hours, 22:00–07:00 by default, in their own time zone. They can change both
  times (quarter hours) or turn them off in Settings → Notifications, in a "Quiet hours" card above "Reminders".
    - Events (car service due, road tax, weekly insight) go out at any time outside quiet hours. One that becomes due
      during quiet hours goes out on the first run after they end (the dispatcher runs every 15 minutes and claims only
      when it sends, so nothing is queued). With quiet hours off, events go out at any hour.
    - Nudges (weigh-in, food log) keep their window "chosen time + 120 minutes, never past midnight", minus quiet
      hours. A 06:30 weigh-in nudge with quiet hours until 07:00 goes out at 07:00. A nudge whose whole window lies in
      quiet hours (e.g. a 23:00 food nudge with 22:00–07:00) is not sent; Settings shows under that nudge: ":time is
      inside your quiet hours, so this reminder won't be sent." This is a note, not a validation error.
    - Quiet hours may span midnight (22:00–07:00) or not (13:00–14:00). Start and end must differ, and quiet hours
      last at most 20 hours, so events always have at least 4 hours a day to arrive.
    - The test push ignores quiet hours (the user just pressed the button).
- **Bell.** A bell in the app header (phone and desktop) with the number of unread items ("9+" above 9) opens a
  "Notifications" page (`/inbox`) listing every event reminder the app sent to this user from now on, newest first,
  grouped "Today" and "Earlier" (by the user's own day), 20 per page.
    - Every enabled event reminder lands in the bell whether or not the user has push, and whether or not push is
      configured on the server. Users with push also get the push, as today.
    - Nudges stay push-only and never appear in the bell. The test push never appears in the bell.
    - Opening the page marks everything read; the items shown on that visit still carry a "New" marker, and the badge
      clears. Tapping an item follows its link (the car, Insights, …).
    - Items are kept 90 days. The text is stored as sent (in the user's language at that moment).
    - Empty state: "No notifications yet. Car, road tax and insight reminders show up here, even when push is off."
      plus a "Turn on push notifications" link to Settings → Notifications when the user has no device.
    - The Settings note for users without a device changes from "Reminders reach you once notifications are on for at
      least one device." to "Car, road tax and insight reminders always show under the bell. Turn on notifications on a
      device to also get them, and the daily nudges, as push notifications."
- **Road tax.** Each car has one optional "Road tax expires on" date.
    - Entered in the car form (add and edit) and from a "Road tax" card on the car page (between the header and
      "Update odometer"). The card shows the date and a status badge; "Renewed" opens a sheet with the date pre-filled
      as the old expiry + 1 year (editable). Without a date: "Add your road tax expiry date to get reminders." and an
      "Add date" button. Expired more than 30 days ago: an extra line "Renewed already? Update the date."
    - Status against the user's today: Not set; Valid (more than 30 days left); Expiring soon (0–30 days); Expired
      (before today). Badge text, never colour alone: "Road tax valid", "Road tax expires in :days days", "Road tax
      expires tomorrow", "Road tax expires today", "Road tax expired". The car list shows the badge when expiring soon
      or expired.
    - A new reminder type "Road tax reminders" (event, on by default) sends the current stage once:

        | Days left     | Stage     | Title                          |
        | ------------- | --------- | ------------------------------ |
        | 30 … 8        | `d30`     | Road tax expires in :days days |
        | 7 … 2         | `d7`      | Road tax expires in :days days |
        | 1             | `d7`      | Road tax expires tomorrow      |
        | 0             | `d0`      | Road tax expires today         |
        | −1 … −30      | `expired` | Road tax expired               |
        | > 30 or < −30 | none      | (badge only)                   |

        Body ":vehicle: expires on :date" (`:vehicle` = name, plus " (PLATE)" when a plate is set); expired: ":vehicle:
        expired on :date. Renew it and update the date." Several cars in one run: one push "Road tax needs attention" /
        ":count cars have road tax expiring soon or expired." opening the car list.

    - A date entered late sends only its current stage (5 days left → only `d7`); a new date re-arms every stage.
- **Export** (from quick wins): `cars.csv` gains a `road_tax_expires_on` column.

## Non-goals

- Insurance, Puspakom, licence or permit dates (Adam: road tax only).
- Per-item read state, "mark as unread", delete from the bell, or marking an item read when its push is tapped.
- Live updates of the bell while a page is open (it refreshes on the next page visit).
- Showing the bell's past for reminders sent before this release.
- Per-reminder-type quiet hours, or a user-chosen lead time for road tax.
- Changing the Today page's "Next car service" card.

## Anti-goals

- The bell never shows another user's items, nudges, the test push, or anything for a disabled account.
- Disabled users (`users.disabled_at` not null) get no pushes and no bell entries.
- A reminder is never shown or pushed twice for the same due state, and never lost: the bell row, the push job and
  the send-once claim commit or roll back together.
- Quiet hours never silently stop all event reminders (start ≠ end, at most 20 hours).
- Push and bell text never contain anything beyond the car's name and plate, dates and fixed copy (a lock screen is
  readable by anyone nearby).

## Approaches

- **Bell storage.** (A) Laravel's `notifications` table and database channel; (B) a custom `inbox_items` table;
  (C) extra columns on `sent_reminders`. **Chosen: A**, with two adjustments: the bell row is written by a small
  synchronous notification (`InboxNotification`, `database` channel only, `notifyNow`) inside the claim transaction,
  while the existing queued `ReminderNotification` stays push-only. So a failed push job never loses the bell row, the
  test push (which reuses `ReminderNotification`) can never reach the bell, and the existing push tests stay valid.
  `notifiable_id` gets a foreign key to `users` with cascade (only users are notifiable here), so deleting an account
  removes its bell; `data` is `jsonb` so a car's items can be found by subject and url. C mixes the send-once log with
  UI; B re-implements what Laravel ships.
- **Quiet hours vs the event window.** Replace (Adam's decision) rather than layer on top. The default 22:00–07:00
  keeps the 07:00 weigh-in default outside quiet hours.
- **Quiet hours storage.** Two nullable `time` columns on `users` (`quiet_from`, `quiet_until`, default 22:00 and
  07:00; both null = off) rather than a settings table: one pair per user, read on every dispatcher run with the user.
- **Road tax storage.** One nullable `date` column on `vehicles` rather than a renewals table: one fixed renewal per
  car (YAGNI); the row's cascade keeps deletion free.
- **The "inside quiet hours" note.** Computed in the browser from the form's current values (a small TS helper with
  its own tests, mirroring `ReminderWindow`), so it updates while the user picks times. The server rule stays the
  authority for sending.
- **Bell page size.** 20 per page with the "Newer / Older" page links the service history already uses, not a new
  infinite-scroll pattern.

## Edge cases

- **Already expired when entered:** up to 30 days ago → one `expired` reminder; older → badge and "Renewed already?
  Update the date." only.
- **Far-future date:** nothing until 30 days before.
- **Date changed before a stage fires:** new due key, the old stage never fires.
- **Car deleted:** its bell items go too (subject `vehicle:{id}:…` or url `/vehicles/{id}`, including a one-car
  summary); other cars' items stay, even car 10 when car 1 is deleted.
- **First deploy:** users without a device were never claimed, so their first run puts every currently due service
  into the bell at once (one summary per type). Users with a device were claimed already, so their bell starts empty.
  Mention in the release notes.
- **Time zone change:** quiet hours are wall-clock and follow the user; road tax stages use the new today; a nudge may
  repeat or skip once (as today).
- **Language switch:** older bell items stay in the language they were sent in.
- **Push tapped on the phone:** the bell item stays unread until the bell page is opened (accepted for v1).

## Constraints

Existing stack and rules: Laravel modules in `app/Modules/`, Pest tests (time frozen where it matters), WCAG 2.2 AA
and the UI guide (`.superpowers/sdd/designs/ui-guide.md`), English first with Malay added for parity, PHPDoc, DTOs,
every query scoped to the signed-in user, one migration per schema change, README, CHANGELOG and
`docs/features/reminders.md` + `docs/features/vehicles.md` updated. Malay terms: road tax = "cukai jalan", quiet hours =
"waktu senyap", notifications = "pemberitahuan".

## Left to the builder

The bell's exact icon size inside its 44 px target; the badge colours (existing status-badge palette); the Malay
wording; whether the road tax field sits before or after "More" in the add-car form (it must be visible in the edit
form); the order of the "Road tax" card's buttons (primary on the right).
