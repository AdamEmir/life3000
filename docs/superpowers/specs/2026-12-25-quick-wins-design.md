# Quick wins: home-screen shortcuts, goal date estimate, export my data

Date: 2026-12-25. Size: small change (short design). First batch of the feature roadmap Adam picked on 2026-12-25
(later batches: reminders upgrade, food, body).

## Why

Adam asked for features that make the app the best experience, ones he hadn't thought of. These three are small,
independent, and visible right away: faster logging from the phone's home screen, a motivating answer to "when will I
reach my goal?", and the user's own data in their hands (expected under Malaysia's PDPA).

## Goals

- **Home-screen shortcuts.** Long-pressing the installed app shows Log food, Log weight and Today. Log food and Log
  weight open their page with the log form already open.
- **Goal date estimate.** On the Weight page, and as one line on Today, from the profile's `goal_weight_kg` and the
  trend of the last 28 days of weigh-ins:
    - "At your current pace you'll reach 70 kg around 14 March."
    - Fewer than 14 days between the first and last entry in that window, or fewer than 4 entries: "Log a few more days
      to see an estimate."
    - Trend flat or moving away from the goal: "You're moving away from your goal." (flat: "Your weight is steady.")
    - Goal reached (within 0.5 kg): "You've reached your goal."
    - Pace faster than 1% of body weight a week toward the goal: an extra, gentle "That's faster than the usual safe
      pace." note.
    - No goal set: nothing shown (Weight page links to Body profile to set one).
    - An estimate further than 2 years out is shown as "more than 2 years away".
- **Export my data.** Settings gets a "Your data" section with one Download button. It needs a recent password
  confirmation, then streams a ZIP named `life3000-export-YYYY-MM-DD.zip` with one CSV per area: meals with their foods
  (all nutrient columns), My foods, weight entries, body profile and targets, cars, odometer readings, service records
  with their items and costs, service schedules, reminder settings. Dates in the user's time zone, ISO format; numbers
  with a dot decimal; UTF-8 with a BOM so Excel opens Malay text correctly.

## Non-goals

- Photos, receipts, AI insights and chat are not exported (Adam's choice: spreadsheets only).
- No import.
- No scheduled or emailed exports.
- Shortcut names are not translated: the manifest is one static file for every user, so they are English.

## Anti-goals

- The export never contains passwords, 2FA secrets, recovery codes, passkeys, push subscription endpoints or keys,
  session data, or another user's rows.
- The goal estimate never shames or pushes toward unsafe loss; wording stays neutral and encouraging.

## Approaches

- Goal estimate — linear fit (least squares) of weigh-ins over the last 28 days vs. comparing two 7-day averages.
  Chosen: least squares, because it uses every entry and is stable with gaps; two-average comparison is noisier with
  few entries. Computed in PHP on request (no AI, no stored value).
- Export — built on the request and streamed vs. a queued job that emails a link. Chosen: streamed, because one
  person's data is small (thousands of rows at most) and it avoids storing a file of personal data on the server.
- Shortcuts — manifest `shortcuts` with a query flag (`?log=1`) that the page reads to open its form vs. separate
  routes. Chosen: query flag; no new routes.

## Constraints

Existing stack and rules: Laravel module in `app/Modules/`, Pest tests, WCAG 2.2 AA, English first (Malay strings added
for parity), PHPDoc, DTOs, README and CHANGELOG updated. Shortcut icons 96×96 PNG in the brand style.

## Left to the builder

Where exactly the Today line sits; CSV column order; the module that owns the export (a new `Account` area or
`Profile`).
