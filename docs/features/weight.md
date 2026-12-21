# Weight

Log your weight and see the trend. Module: `app/Modules/Weight`; page: `resources/js/pages/weight/Index.vue`.

## What it does

- Log a weight (20-400 kg, up to two decimals; a decimal comma such as `72,5` is accepted) with an optional body-fat
  percentage and note.
- Line chart with the daily weight, a 7-day average line and a dashed goal line when a goal weight is set.
  Ranges: 1M / 3M / 1Y / All (unknown values fall back to 3M).
- History list (30 per page) with edit and delete (delete asks for confirmation with SweetAlert2).
- The Today page shows the latest weight and the 7-day change.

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
- Metric only; weight is stored as `decimal(5,2)`.
