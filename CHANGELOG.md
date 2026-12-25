# Changelog

All notable changes to Life3000 are recorded here. The format follows [Keep a Changelog](https://keepachangelog.com),
and versions follow [Semantic Versioning](https://semver.org). See [`docs/git-workflow.md`](docs/git-workflow.md)
for how releases are made.

## [Unreleased]

## [0.5.0] - 2026-12-25

Four feature batches: quick wins (goal date, your data, home-screen shortcuts, admin), reminders (quiet hours,
the bell, road tax), food (water, streak, more nutrients, trends) and body (measurements, waist-to-height ratio,
progress photos). See [`docs/releases/v0.5.0.md`](docs/releases/v0.5.0.md).

### Added

- Body measurements: Body → Measurements logs waist, hip, chest, arm, neck and thigh in cm (one row a day; a second
  save on the same day merges), with a chart per site, a history you can edit or delete and a "How to measure" guide.
- Waist-to-height ratio: the latest waist divided by your height, with a neutral band label and a note that it is a
  screening marker, not a diagnosis.
- Progress photos: Body → Photos stores front, side and back photos privately (re-encoded without location data,
  encrypted with `APP_KEY`, never sent to AI or included in the export). They stay hidden until tapped and hide again
  after a minute of inactivity or when you leave the page. A retake for the same day and pose replaces the photo.
  Deleting the account removes the photos. Keep `APP_KEY` backed up (and a rotated key in `APP_PREVIOUS_KEYS`).
- Compare: put two photos of the same pose side by side (the older one is "Before") with the weight and waist from
  those days.
- Water: log water by the glass (250 ml, up to 40 a day) on Today and the Food page, with Undo (a 6-second toast)
  instead of a confirm. The daily goal is 35 ml per kg of your latest weight (1.5 to 4 L, in whole glasses; 2 L without a
  weight) or your own in Body & targets; water is in the data export (`water.csv`).
- Water reminder: an optional afternoon nudge (off by default, 15:00) that is sent only when you are under half your
  daily goal. Push only (never in the bell); a nudge time set inside quiet hours is never sent (Settings shows a note).
- Nutrient totals: the Food page has a "More nutrients" section with total sugar and added sugar, fibre and sodium
  against WHO-based limits (added sugar under 10 % of your calorie target, fibre at least 25 g, sodium under 2,000 mg),
  with a count of how many foods they are based on. My foods and past foods keep these nutrients when you add them
  again.
- Logging streak: Today shows how many days in a row you logged a meal (today may still be open; water does not count),
  and the week strip on Today and the Food page marks the days with a meal.
- Food trends: Food → Trends shows daily calories and protein over 7, 30 or 90 days against your targets (days
  without food are gaps, not 0) and the average added sugar, fibre and sodium per logged day against their limits.
- Quiet hours: Settings → Notifications has a "Quiet hours" card (default 22:00 to 07:00, in your own time zone, quarter
  hours, at most 20 hours, or off). No reminder is sent inside them; one that falls due then goes out when they end.
- Notification bell: a bell in the header counts your unread reminders ("9+" above nine) and opens the Notifications
  page (`/inbox`), which lists every car service, road tax and weekly insight reminder from now on, newest first. It
  works without push. Items are kept 90 days.
- Road tax: each car has an optional "Road tax expires on" date (car form and a Road tax card with a status badge and
  "Renewed"). A new "Road tax reminders" type sends a reminder 30 and 7 days before, on the day and once after the
  date; the car CSV export gains `road_tax_expires_on`.
- Goal date estimate: with a goal weight set, the Weight page and Today say when you should reach it at your current
  pace, from the last 28 days of weigh-ins. It stays quiet until there are enough entries.
- Your data: Settings → Your data downloads everything you logged as a ZIP of CSV spreadsheets, after confirming
  your password. No photos, AI text or secrets are included.
- Home-screen shortcuts: long-press the installed app icon for Log food, Log weight and Today.
- Admin area (owner only, made with `php artisan admin:grant`): AI usage, AI settings that override `.env` (with
  "Use .env value"), users (disable and enable), and app health (queue, failed jobs, push failures, scheduler). AI
  call logs are pruned after 90 days and push failures after 30. See [`docs/features/admin.md`](docs/features/admin.md).
- Background meal estimates: pressing Estimate closes Log food, an "Analysing food…" card shows under the meal while
  the AI works, and the meal is saved by itself when it answers. A failed one offers Try again and Dismiss. With foods
  already in the form, the estimate still fills the form for a check.

### Changed

- The nav item "Weight" is now "Body" (Weight, Measurements and Photos tabs); it still opens `/weight`.
- Measurements are in the data export (`body-measurements.csv`, eleven spreadsheets in all) and in the weekly insight
  (numbers and the waist-to-height ratio only).
- The CI workflow installs the `gd` and `exif` PHP extensions that photo handling needs.
- Today: the Food card lists your first two meals and "+ N more", with the water row under it. The data export gains
  `water.csv`, and `my-foods.csv` and `body-profile.csv` gain the new nutrient and water
  goal columns.
- Quiet hours and nudges: with the default quiet hours (22:00 to 07:00), a daily nudge set inside them (for example a
  22:30 meal reminder or a 05:00 weigh-in) is never sent until you change your quiet hours or the nudge time. Settings
  shows a note under such a nudge.
- Event reminders (car service, road tax, weekly insight) are no longer limited to 09:00 to 21:00: they follow your
  quiet hours, 22:00 to 07:00 by default. Daily nudges keep their window, minus quiet hours.
- Users without a push device now get event reminders in the bell. The first dispatcher run after the upgrade adds
  one batch of whatever is already due (one summary per reminder type) to their bell; users with a device were
  already sent those (if the server had VAPID keys before the upgrade), so their bell starts empty.
- All three AI jobs (estimates, weekly insight, chat) have a fixed 170 s job timeout, and the AI timeout setting is
  capped at 150 s.
- Edit meal no longer shows the "What did you eat?" box: change the foods by hand or with Fix with AI.
- AI meal estimates know Malaysian food, drinks and chain menus, give foods their proper name ("McDonald's
  Prosperity Burger (beef)", not the words typed), split a set meal into its parts, and explain each number from the
  food itself ("Bun about 180 kcal, beef patty 240…") instead of from an earlier estimate.
- An AI answer with a list or object closed in the wrong order or left open is repaired and read instead of failing.
- Food: a Monday-to-Sunday week strip replaces the previous and next day buttons, so any day of the week is one tap
  away; arrows step a week back or forward, and "Today" jumps back. Each meal shows its protein, carbs and fat.
- Back to the original black, white and grey colours, with the teal app icon. Protein, carbs and fat each have their
  own colour on the bars and the meal lines.
- Weight: the chart joins each weigh-in into one line, with the 7-day average as a faint line behind it, and shows
  less grid and fewer labels.
- Log food: a photo is attached first and shown as a thumbnail you can remove or change. Type a note with it, like
  "half the rice" or "2 pieces of chicken", and press Estimate: the AI gets the photo and the note together.
- Log food: a meal total card (kcal, with protein, carbs and fat tiles) sits above the foods, and each food is a card
  that folds to its name, amount and macro line; tap it to edit. New blank foods open ready to type in.
- Log food: the AI also estimates total sugar, added sugar, fibre and sodium, each with its own "why" line, and the
  weight it assumed ("1 plate · about 450 g"). They can be edited on each food; one left blank means "not known".
- Icons for each nutrient (a drumstick for protein, wheat for carbs, a drop for fat, and more) replace the colour
  dots, and "Why these numbers" reads more easily: each line has its icon and name as a heading, with the
  explanation under it.
- AI: `LLM_REASONING_EFFORT` sets how hard the model thinks (`low`, `medium`, `high`, `xhigh`; empty is the model's
  default), and `llm:smoke --effort=…` compares the levels on the real model.

## [0.4.0] - 2026-12-23

Milestone M5 (AI logging), Milestone M6 (Reminders) and Milestone M7 (Insights), plus a pass on how logging food
feels and Bahasa Melayu for all of it.

### Added

- Food: describe a meal or take a photo of it, and an AI estimates the foods and their kcal and macros. You check and
  edit them, then Save; a food the AI was unsure about says "Check this". The meal keeps its photo.
- Car: "Scan receipt" reads a workshop receipt photo into the service form (date, km, workshop, total, the services
  and their costs, other lines in the notes). The saved record has a "View receipt" link.
- Food: "Fix with AI" redoes the rows from a typed correction ("no egg, half the rice"), on a new meal or when editing.
  A row with numbers but no name gets a name from the AI.
- Food: a portion control (½×, 1×, 1½×, 2×) scales a meal's amounts, and AI-estimated foods have "Why these numbers"
  notes that are saved with the meal.
- Estimates run in the background with a waiting state, Cancel and Try again, and are limited per user per hour.
  Photos are private to their owner and deleted with the meal, record, car or account.
- [AI logging](docs/features/llm.md) documents the flow, settings and limits.
- Settings → Notifications: turn push notifications on for a device, see and remove your devices, and send a test
  notification.
- Car: a push when a service is due soon or overdue; it is sent once, and again when the next service comes due.
- Optional weigh-in and food-log nudges at a time you choose, sent only on days you haven't logged yet.
- Tapping a notification opens the matching page, and logging out turns notifications off for that browser.
- [Reminders](docs/features/reminders.md) documents the engine, setup and the production checklist.
- Insights (M7): a weekly AI insight on Monday morning about last week's food, weight and car logs (a headline, a few
  observations and a suggestion), written once logs exist on at least 3 days, with "Try again" when it fails.
- Insights page: this week's insight, the chat, then earlier insights (up to 12, collapsed).
- Chat over your own logs: ask a question and get a plain-text answer, with Cancel, Try again and Clear chat.
  Enter sends on a computer; on a phone Enter adds a line and Send sends. Limited to 30 a hour.
- Today shows a "This week's insight" card that links to Insights.
- A push "Your weekly insight is ready" that never carries the insight's text. Turn it off in Settings → Notifications.
- Meal photos and receipt scans accept any common image format and PDF.
- [Insights](docs/features/insights.md) documents the flow, safety rules, settings and local testing.

### Changed

- New navy and mauve palette, softer dark mode and rounded controls.
- "Log food" starts small: tap one of your usual meals for that meal type ("Eat these again", from the last 30 days)
  and Save, or type and pick from My foods and foods you logged before. Each food is a compact line with a ⋯ menu,
  and Save shows the meal's total.
- Submit buttons sit on the right of their form, with Cancel beside them and Delete on the left. The sign-in pages
  and the phone's floating "Log food" button stay full width.
- The keyboard focus ring is clearer, in light and dark mode.
- The AI gets up to 120 s to answer, instead of 60 s, so a slow weekly insight or chat answer still arrives.
- Every screen added since v0.3.0 is in Bahasa Melayu.

### Fixed

- On a phone, Delete meal stays on the same row as Cancel and Save (as an icon, still named "Delete meal").

## [0.3.0] - 2026-12-22

Milestone M4 (Nutrition).

### Added

- Food (M4): log meals as a list of foods with kcal and optional protein, carbs and fat. Each day shows its meals and a
  kcal ring and macro bars against your targets ("970 kcal left", "300 kcal over"), with previous and next day.
- My foods: save foods you eat often and add them to a meal in a tap; logged meals keep their own copy.
- Today shows a "Food today" card with the ring and today's meals, and the phone's main action is now "Log food".
- A double-tapped or retried Save logs a meal only once.
- The Food and Today pages move to the new day when the app is reopened after midnight.

### Fixed

- A number whose first thousands group is zero, such as `0,125`, is refused instead of being read as 125 (service
  costs, and quantities and macros in Food).
- Confirmation dialogs opened from a bottom sheet can be clicked and reached by keyboard.
- Service costs with more than 2 decimal places are refused with a clear message, instead of being rounded.
- The odometer conflict message shows the date as the pages do ("Dec 1, 2026", "1 Dis 2026"), not `2026-12-01`.
- A custom service type can no longer copy a catalogue name or one of your own types in any case ("engine oil"),
  so the service picker never lists a name twice.
- In the service form, a ticked service stays visible when only tracked services are shown, so everything that
  will be saved, and any error on it, is on screen.
- Day and month counts use the right plural: "1 day late", "Every 1 month".
- The weight chart's date labels no longer run into each other at the end of the range.

## [0.2.0] - 2026-12-22

Milestone M3 (Vehicles), plus a new landing page.

### Added

- Car (M3): add cars with their odometer, then log odometer readings and service visits. Each visit records the
  services done, the costs in ringgit, the workshop and notes.
- A service catalogue (engine oil, filters, tyres, brakes, battery, aircond and more) with default intervals, per-car
  schedules you can change, and your own service types.
- What is due: each service is due by km or by date, whichever comes first. The km limit gets an estimated date
  from your average km per day, and each service has a status badge (Overdue, Due soon, OK, No record yet).
- The Today page shows the most urgent car service across your cars.
- Odometer values must fit the car's history, so a typo such as 4,500 for 45,000 is refused with the conflicting
  reading named. Thousands separators and ringgit amounts such as `RM 1,250.50` are read as typed.
- A landing page at `/` in place of the starter page: what Life3000 does, with screenshots, what is coming next and
  how to install it on a phone. Guests can switch it between English and Bahasa Melayu; signed-in visitors get a
  button back into the app.

## [0.1.1] - 2026-12-21

### Fixed

- Time zones: legacy names that browsers still report (for example `Asia/Calcutta`, `Europe/Kiev`) are now stored as
  the current IANA name (`Asia/Kolkata`, `Europe/Kyiv`) at sign-up and in Preferences. Before, servers without the
  legacy zone aliases (such as Ubuntu 24.04) could refuse them in Preferences.

## [0.1.0] - 2026-12-21

The first development release, covering milestones M1–M2.

### Added

- Accounts: sign-up with email verification, password reset, two-factor authentication and passkeys.
- English and Bahasa Melayu, including validation messages and emails, with a per-user language and time zone.
- Mobile-first app shell with bottom tabs on phones and a sidebar on desktop, light and dark themes.
- Installable PWA: manifest, service worker (never caches pages or user data) and offline page.
- Body profile with daily calorie and macro targets (Mifflin-St Jeor), each target editable.
- Weight log: one entry per day, trend chart with a 7-day average, goal line and 1M / 3M / 1Y / All ranges, plus
  editable history.
- Today page with targets, latest weight and the 7-day change.
- Interaction design:
    - a pulse confirms each save, and history rows morph into the edit sheet;
    - icons cross-fade, and the bottom sheet rubber-bands when dragged;
    - the chart reveals left to right;
    - large thumb-zone actions and ±0.1 kg steppers;
    - saves show at once, and pages load ahead of the tap.
- Every motion effect respects _reduce motion_.
- Life3000 logo across the app, the favicon and the PWA icons.

### Security

- Pages and Inertia responses are never cached by the service worker.
- Inertia history is encrypted on HTTPS and cleared on logout.
- `TRUSTED_PROXIES` setting so HTTPS is detected behind a proxy.
- The test suite refuses to run against any database whose name doesn't end in `_test`.

[Unreleased]: https://github.com/AdamEmir/life3000/compare/v0.5.0...develop
[0.5.0]: https://github.com/AdamEmir/life3000/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/AdamEmir/life3000/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/AdamEmir/life3000/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/AdamEmir/life3000/compare/v0.1.1...v0.2.0
[0.1.1]: https://github.com/AdamEmir/life3000/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/AdamEmir/life3000/releases/tag/v0.1.0
