# Weight

Log your weight and see the trend. Module: `app/Modules/Weight`; page: `resources/js/pages/weight/Index.vue`.

## What it does

- Log a weight (20-400 kg, up to two decimals; a decimal comma such as `72,5` is accepted) with an optional body-fat
  percentage and note. The form shows only Weight (with -0.1 / +0.1 kg steppers; an empty field is first filled with
  the latest weight) and Save; the date (today by default), body fat and note sit behind "More".
- Saves are optimistic: the history row and the Latest card change at once and roll back if the server refuses
  (see `docs/features/ui-motion.md`).
- Line chart with the daily weight, a 7-day average line and a dashed goal line when a goal weight is set.
  Ranges: 1M / 3M / 1Y / All (unknown values fall back to 3M).
- History list (30 per page) with edit and delete (delete asks for confirmation with SweetAlert2). Tapping a row
  or its pencil opens the edit sheet (a bottom sheet with a drag handle on phones).
- The Today page shows the latest weight and the 7-day change.
- With a goal weight set, a line under the chart (and on Today) says when you should reach it at your current pace.

## Business rules

- **One entry per day.** `weight_entries` has a unique index on `(user_id, measured_on)`. Logging again for the same
  day replaces that day's entry (also when two taps arrive at once), so there is never a duplicate row.
- **Editing** may not move an entry onto a date that already has another entry: 422 on `measured_on`, the edit sheet
  stays open.
- **Time zone.** "Today" is the user's today (`users.timezone`, default `Asia/Kuala_Lumpur`); `app.timezone` stays
  UTC. The date defaults to the user's today and may not be in the future.
- **7-day average** (`WeightTrend`): for each point, the mean of the entries dated within the 7 calendar days ending
  on that date, inclusive, rounded to 2 decimals.
- **7-day change on Today:** latest weight minus the newest entry dated at least 7 days before the latest entry;
  empty when no such entry exists.
- **Ownership.** Every query goes through `$user->weightEntries()`; another user's entry id is a 404.
- **Goal date estimate** (`GoalEstimator`), checked in this order:
    1. **Reached**: the latest entry is within 0.5 kg of the goal (checked first, whatever the trend).
    2. **Not enough data**: the fit uses the entries of the last 28 days (today and the 27 days before) and needs at least
       4 entries spanning at least 14 days; otherwise it says to log a few more days.
    3. **Steady**: a fitted slope under 0.01 kg a day.
    4. **Moving away**: direction comes from the latest actual weight. It says so only when the slope points the other
       way from the goal (a gain with a loss goal, or the reverse).
    5. Otherwise the date comes from the fitted straight line, projected to today. It is never in the past: if the line
       has already crossed the goal the date is today. More than 2 years out reads "more than 2 years away".

    If the pace is over 1% of body weight a week, a gentle note says it is faster than the usual safe pace. It only
    shows together with a date (on track, or more than 2 years away), never for steady or moving away. The wording is
    always neutral and encouraging.

- Metric only; weight is stored as `decimal(5,2)`.

## Weigh-in reminder (M6)

`WeighInNudge` (`app/Modules/Weight/Reminders`) is an optional daily push, off by default and set to 07:00, at a time the
user picks. It is sent only when no weight is logged for the user's local day, and tapping it opens Weight. See
[Reminders](reminders.md).

## Home-screen shortcuts

The web app manifest lists three shortcuts (long-press the installed icon): Log food (`/food#add-food`, opens a new
meal), Log weight (`/weight#log-weight`, focuses the weight field) and Today. See `public/manifest.webmanifest`.
