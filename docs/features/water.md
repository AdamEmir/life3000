# Water

Log water by the glass on Today and on the Food page, against a daily goal. Module: `app/Modules/Water`; component:
`resources/js/components/water/WaterRow.vue`. Related: [Nutrition](nutrition.md) · [Reminders](reminders.md) ·
[Profile and targets](profile-targets.md).

## What users get

- **A slim row** shows `Water`, a progress bar, "5 of 11 glasses" and the litres, with `Glass` (add) and `Remove a glass`
  buttons. It sits at the bottom of the "Food today" card on Today (today) and under the summary on the Food page (the
  shown day, so a past day can be filled in).
- **One glass is 250 ml.** No other sizes and no drink types.
- **Undo, not confirm.** `Glass` updates the row at once and, once stored, shows a 6-second toast "Added a glass" with
  **Undo**, which removes exactly that glass (by its `client_key`). `Remove a glass` (shown once the count is above 0)
  removes the day's newest glass with no dialog.
- **Goal reached:** the bar is full and the row says "Goal reached" with a check icon, not colour alone. The count is
  announced as one sentence ("5 of 11 glasses") in a `role="status"` region.
- **At most 40 glasses (10 L) a day.** The 41st is refused with "You can log up to 40 glasses a day."
- **Goal override:** "Daily water (ml)" in Settings → Body & targets (500 to 6,000 in steps of 250). Blank means the
  automatic goal. Like the other targets it is saved with the body profile.

## The goal

`WaterGoal::for($user)`, computed when read, so it follows the latest weight:

1. The user's own `profiles.water_goal_ml` when set.
2. Else the latest weight in kg times 35 ml, clamped to 1,500 to 4,000 ml, then rounded to whole 250 ml glasses (half a
   glass rounds up). 80 kg gives 2,800 ml, so 2,750 ml and 11 glasses.
3. Else, with no weight logged, 2,000 ml (8 glasses), and the row says "Log your weight to personalise this goal."

Basis: the common adult guidance of 30 to 35 ml per kg, using the top end because Malaysia is hot and humid. EFSA's
adequate total water intake (2.0 L for women, 2.5 L for men, about 20 % of it from food) is the sanity check, and the
clamp keeps every result in an ordinary range. It is not medical advice.

## Water reminder

A nudge (Settings → Notifications, type `water`, `WaterNudge`): off by default, default time 15:00 in the user's time
zone. It is sent only when the day's water is under half the goal. Title "Time for some water", body "You're behind on
water today — have a glass." (no numbers on the lock screen). Tapping it opens Today.

It is **push only**: like the other nudges it never appears in the bell or the Notifications page. It is **held during
quiet hours**: a nudge time inside the user's quiet hours is never sent (Settings shows a note), and nudges also
respect the nudge window. See [Reminders](reminders.md).

## Data

| Table        | Notes                                                                                               |
| ------------ | --------------------------------------------------------------------------------------------------- |
| `water_logs` | `user_id` (cascade), `drunk_on` (the user's local date), `ml` (250), `client_key` (unique per user) |
| `profiles`   | `water_goal_ml` (nullable): the user's own goal                                                     |

Every query starts at `$user->waterLogs()`; another user's glass is never reachable. The data export gains `water.csv`
(`drunk_on`, `ml`, `created_at`) and `water_goal_ml` in `body-profile.csv`.

## Routes

| Method | Path                 | Name                | Notes                                                       |
| ------ | -------------------- | ------------------- | ----------------------------------------------------------- |
| POST   | `/water`             | `water.store`       | one glass for `date` with a `client_key`; a retry adds none |
| DELETE | `/water/last`        | `water.destroyLast` | the newest glass of `?date=Y-m-d`                           |
| DELETE | `/water/{clientKey}` | `water.destroy`     | Undo: that glass only                                       |

A date outside 2000-01-01 to the user's today is refused (422).

## Tests

- Feature: `tests/Feature/Water/WaterGoalTest.php` (formula, clamp, rounding, override, default),
  `WaterLogTest.php` (log, retried key, 40 a day, undo, ownership, dates) and `WaterNudgeTest.php` (under, at and over half
  the goal, the local day, opt-in default, once at the chosen time, disabled accounts); `tests/Feature/Account/DataExportTest.php` (`water.csv`).
- JS: `tests/js/lib/water.test.ts`.
