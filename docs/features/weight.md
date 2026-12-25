# Body (weight, measurements, progress photos)

Log your weight, tape measurements and private progress photos, and see the trends. Module: `app/Modules/Weight`;
pages: `resources/js/pages/weight/{Index,Measurements,Photos}.vue`.

## Body tabs

The nav item is **Body** (Malay "Badan") in the sidebar and the phone's bottom bar. It opens `/weight`. The page has
three tabs, each its own route with its own props, shown as links in a `<nav aria-label="Body sections">` with
`aria-current="page"` (not ARIA tabs):

- **Weight** (`/weight`): the weight log described below.
- **Measurements** (`/weight/measurements`).
- **Photos** (`/weight/photos`); this link is never prefetched.

The weigh-in reminder, the Today card and the "Log weight" shortcut keep their names.

### Weight

#### What it does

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

## Measurements

One row per user per day (`body_measurements`), six sites in cm with one decimal (a decimal comma such as `84,5` is
accepted):

| Site  | Range (cm) | Shown        |
| ----- | ---------- | ------------ |
| Waist | 40-200     | always       |
| Hip   | 50-200     | always       |
| Chest | 50-200     | always       |
| Arm   | 15-70      | always       |
| Neck  | 20-70      | "More sites" |
| Thigh | 25-100     | "More sites" |

"More sites" also holds the date (today by default, never in the future) and a note (up to 255 characters).

- **At least one site** per save ("Enter at least one measurement.", on the waist field).
- **Same-day save merges.** Only the sites you send overwrite; blank sites keep that day's earlier value (waist in the
  morning, hip later). Clearing a value is done in the edit sheet, which saves the row as shown.
- **Editing** onto a date that already has measurements is a 422 ("You already have measurements for that day.").
- **Ranges** 1M / 3M / 1Y / All (default 3M). Each site with a value in the range gets a small line chart (a stat line
  when it has fewer than 4 points), the latest value and the change in the range. Waist comes first.
- **History** (30 per page) with edit (a sheet) and delete (SweetAlert2 confirm naming the date).
- **Ownership.** Every query goes through `$user->bodyMeasurements()`; another user's id is a 404.
- **Waist-to-height ratio** = latest waist / profile `height_cm`, shown with 2 decimals. The band is read from the
  shown (rounded) value, so 0.50 is never labelled "Healthy range":

    | Ratio       | Label                 |
    | ----------- | --------------------- |
    | under 0.40  | Below the usual range |
    | 0.40-0.49   | Healthy range         |
    | 0.50-0.59   | Increased risk        |
    | 0.60 and up | High risk             |

    The tile says it is "A screening marker, not a diagnosis". Without a height it links to Body & targets; without a
    waist it asks you to log one.

- **How to measure**: a disclosure under the form with tips for each site.
- In the data export as `body-measurements.csv`; in the weekly insight as numbers only (see [Insights](insights.md)).

## Progress photos

One photo per user, date and pose (front, side, back). Taking another photo for the same date and pose **replaces**
the old one (and deletes its files); this is safe when the save is tapped twice. A photo must be a JPEG, PNG or WebP
up to 5 MB, each side 300-4,096 px.

- **Add photo** (a sheet): date (today by default, never in the future), pose and a photo from the gallery or camera.
- **Grid** grouped by month, newest first; each tile keeps the photo's aspect ratio so nothing shifts as it loads.
- **Hide until tapped** (a per-user setting, on by default). Each tile is a neutral "Tap to show" button and the image
  is only requested after the tap. Shown photos hide again when the page or app goes to the background
  (`visibilitychange` hidden, `pagehide`), when you leave the Photos tab, and after 60 seconds without a tap or key
  press (`photoReveal.ts`, `IDLE_MS`). With the setting off, tiles load lazily.
- **Full view** (a dialog) with **Delete photo** (SweetAlert2 confirm naming the pose and date).
- **Delete all progress photos** asks for your password.
- **Compare**: pick a pose and two photos (default: the oldest and newest of that pose), side by side at the same size.
  The older photo is always "Before" and the newer "After", whichever order you pick them in. Under each: the date,
  and the weight and waist from that day or the nearest within 3 days (the earlier wins a tie), or "No weight within
  3 days". With fewer than two photos of a pose it asks you to add another. It respects Hide until tapped (one
  "Tap to show both" button).

### Privacy of progress photos

| Threat                         | Rule                                                                                                                                                                                                                                                                                                                                                |
| ------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Someone else's photo URL       | Served only by `GET /weight/photos/{id}/image?size=thumb\|full` behind `auth` + `verified`, looked up with `$user->progressPhotos()->findOrFail()`, so another user's id is a 404. No public disk, no `Storage::url`, no signed URLs, no download button.                                                                                           |
| Paths leaking                  | Props carry `id, takenOn, pose, width, height, version, weightKg, waistCm` only; `path` and `thumb_path` are `$hidden` on the model; file names are UUIDs.                                                                                                                                                                                          |
| Caching                        | Image responses send `Cache-Control: private, no-store, max-age=0`, `X-Content-Type-Options: nosniff`, a `default-src 'none'` CSP, `Cross-Origin-Resource-Policy: same-origin` and `Content-Disposition: inline`. The service worker never caches `/weight/photos`.                                                                                 |
| EXIF / GPS (location data)     | Stripped twice: the browser re-encodes the photo (long side 1,600 px), and the server decodes and re-encodes every upload with GD (turned upright first; long side 1,600 px, plus a 400 px thumbnail). A direct upload with GPS data stores none.                                                                                                   |
| Fake or hostile files          | Type and size checks, side lengths read from the header before decoding (no decompression bombs); a file GD cannot decode is a 422.                                                                                                                                                                                                                 |
| Backups and disk copies        | Files are encrypted at rest with the app key (`Crypt`) and decrypted when served, so backups hold ciphertext only. **Back up `APP_KEY`**: without it the photos cannot be opened. If you rotate the key, keep the old one in `APP_PREVIOUS_KEYS`, or the old photos can no longer be opened.                                                        |
| Storage location               | Always the private `local` disk, folder `users/{id}/progress/`.                                                                                                                                                                                                                                                                                     |
| AI                             | Never. No LLM task uses photos, and they are not in the insight or chat summary. An architecture test forbids the photo classes in the Llm, Insights, Admin and Account modules.                                                                                                                                                                    |
| Shoulder surfing, shared phone | Hide until tapped (default on), re-hide on leaving and after inactivity. The phone's app switcher may still show a photo you just looked at.                                                                                                                                                                                                        |
| Deletion                       | One photo: the model's `deleted` hook removes both files. All photos: password-confirmed. **Deleting the account removes the photo folder** (rows go by foreign-key cascade, a `User::deleted` hook removes `users/{id}/progress/`). A failed save (including a disk that refuses a write) removes the files it just wrote and keeps the old photo. |
| Export                         | Measurements yes, photos never.                                                                                                                                                                                                                                                                                                                     |

## Weigh-in reminder (M6)

`WeighInNudge` (`app/Modules/Weight/Reminders`) is an optional daily push, off by default and set to 07:00, at a time the
user picks. It is sent only when no weight is logged for the user's local day, and tapping it opens Weight. See
[Reminders](reminders.md).

## Home-screen shortcuts

The web app manifest lists three shortcuts (long-press the installed icon): Log food (`/food#add-food`, opens a new
meal), Log weight (`/weight#log-weight`, focuses the weight field) and Today. See `public/manifest.webmanifest`.
