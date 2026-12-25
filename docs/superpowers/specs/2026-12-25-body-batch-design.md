# Body: measurements and progress photos

Date: 2026-12-25. Size: medium (four parts, one module). Batch 4 of the roadmap (after quick wins, reminders, food).
Builds on `feat/quick-wins` (the data export it extends). Draft: `.superpowers/sdd/designs/body-batch-draft.md`.

## Why

The scale is a blunt tool: water, salt and muscle move it by a kilo from one day to the next, and someone who trains
can lose fat without losing weight. A tape measure and a photo show the change the scale hides, and the waist is a
better health marker than weight alone. Progress photos are also the most private thing the app will ever hold, so
privacy decides every detail of that part.

## Adam's decisions (2026-12-25, binding)

> ## Body (body-batch-draft.md)
>
> - Weight page gets tabs (Weight / Measurements / Photos); nav item renamed "Body".
> - Waist, hip, chest, arm up front; neck and thigh behind "More sites"; waist-to-height ratio marker.
> - Photos blurred until tapped (default on, can turn off); never to AI; never cached.
> - Weekly AI insight may include measurement trends as numbers only.

## Goals

### Tabs and nav

- The nav item "Weight" becomes **"Body"** (Malay "Badan") in the sidebar and the phone's bottom bar; it still opens
  `/weight`. The weigh-in reminder, the Today card and the "Log weight" home-screen shortcut keep their names.
- The Body page has three tabs, each its own route and its own props: **Weight** (`/weight`, today's page),
  **Measurements** (`/weight/measurements`) and **Photos** (`/weight/photos`). Tabs are links in a
  `<nav aria-label="Body sections">` with `aria-current="page"`, not ARIA tabs. The Photos link is never prefetched.
- Page heading "Body" with the tabs under it; the browser title names the tab ("Weight", "Measurements",
  "Progress photos").

### Measurements

- One row per user per day (`body_measurements`), like weight. Six sites in cm, one decimal, decimal comma accepted:

    | Site  | Range (cm) | Shown        |
    | ----- | ---------- | ------------ |
    | Waist | 40–200     | always       |
    | Hip   | 50–200     | always       |
    | Chest | 50–200     | always       |
    | Arm   | 15–70      | always       |
    | Neck  | 20–70      | "More sites" |
    | Thigh | 25–100     | "More sites" |

    "More sites" also holds the date (today by default, never in the future) and a note (max 255).

- At least one site per save: "Enter at least one measurement." (on the waist field).
- **Same-day save merges**: only the sites sent overwrite; blank sites keep that day's earlier value (waist in the
  morning, hip later). Clearing a value is done in the edit sheet, which saves the row as shown.
- Editing onto a date that already has measurements → 422 "You already have measurements for that day."
- **Range** 1M / 3M / 1Y / All (same as weight, default 3M). For each site with a value in the range: a small line
  chart (a stat line instead when it has fewer than 4 points), the latest value and the change in the range
  ("−3.5 cm"). Waist first, then the table order. Wording stays neutral.
- **Waist-to-height ratio** = latest waist ÷ body profile `height_cm`, shown with 2 decimals. The band is read from
  the shown (rounded) value, so 0.50 is never labelled "Healthy range". Bands (NICE 2022 guideline wording):

    | Ratio       | Label                 |
    | ----------- | --------------------- |
    | under 0.40  | Below the usual range |
    | 0.40–0.49   | Healthy range         |
    | 0.50–0.59   | Increased risk        |
    | 0.60 and up | High risk             |

    Under it: "A screening marker, not a diagnosis. Aim to keep your waist under half your height." No height:
    "Add your height in Body & targets to see your waist-to-height ratio." (link to `profile.body.edit`). No waist yet:
    "Log your waist to see your waist-to-height ratio." Asian waist cut-offs (90/80 cm) are not shown.

- **How to measure** (a disclosure under the form):
    - General: same time of day, before eating, standing relaxed, tape snug but not pressing the skin, same side
      each time.
    - Waist: halfway between your lowest rib and the top of your hip bone, after a normal breath out.
    - Hip: around the widest part of your buttocks, feet together.
    - Chest: around the fullest part, under the armpits, arms relaxed.
    - Arm: upper arm, halfway between shoulder and elbow, arm hanging relaxed.
    - Neck: just below the Adam's apple, tape level.
    - Thigh: around the widest part of one thigh, always the same side.
- History (30 a page): date and the sites logged, edit in a Sheet, delete with a SweetAlert2 confirm ("Delete the
  measurements from 3 Dec 2026?", "Delete" / "Keep").
- Empty state: "No measurements yet. Add your waist to see progress the scale can't show."

### Progress photos

- `progress_photos`: one photo per user, date and pose (`front`, `side`, `back`); a retake of the same date and pose
  replaces the old photo and deletes its files.
- **Add photo** (a Sheet): date (today by default, never in the future), pose, and a file picked from the gallery or
  the camera (`<input type="file" accept="image/*">`). Tip: "Same spot, same light, same clothes. Hold the phone at
  chest height or use the timer." Helper: "A photo for the same day and pose replaces the old one."
- **Grid** grouped by month, newest first; each tile keeps the photo's aspect ratio so nothing shifts as it loads.
- **Hide until tapped** (per-user setting, on by default, a checkbox on the Photos tab: "Hide photos until I tap"):
  each tile is a neutral button "Tap to show" (accessible name "Show front photo, 3 Nov 2026"); the `<img src>` is
  only set after the tap, so nothing is downloaded or drawn before. Shown photos hide again when the page is hidden
  (`visibilitychange`, `pagehide`), when the user leaves the tab, and after 60 s without a tap or key press. Helper
  text: "Photos stay hidden until you tap them, and hide again when you leave the app or after a minute. Your
  phone's app switcher may still show a photo you just looked at." With the setting off, tiles load lazily.
- **Full view** (a Dialog): the full-size photo, its date and pose, and **Delete photo** with a SweetAlert2 confirm
  "Delete the front photo from 3 Nov 2026?" / "The photo is removed for good." / "Delete photo" / "Keep".
- **Delete all progress photos** (a Dialog with the password field, like Delete account): "Every progress photo is
  removed for good. Enter your password to confirm." / "Delete all photos".
- **Compare**: pick a pose and two dates (default: oldest and newest of that pose), shown side by side at the same
  size; under each: date, weight and waist on that day or the nearest within 3 days (earlier wins a tie), or
  "No weight within 3 days". Fewer than two photos of the pose: "Add another front photo on a later day to compare."
  On phones both columns stay half width; tapping one opens the full view. Compare respects Hide until tapped (one
  "Tap to show both" button).
- Privacy note on the tab: "Only you can see these photos. They're stored privately, never sent to AI, and not
  included in your data export."
- Empty state: "No progress photos yet. Take one today to compare later. Only you can see them."

### Weekly insight and export

- The weekly insight's summary gets `measurements`: per site with a value in the 35 days up to the week's end, the
  latest cm and the change against the latest value on or before 28 days earlier; plus the waist-to-height ratio.
  Numbers only; no band words, no photos, nothing about photos. The prompt says measurements belong to the
  "weight" area and are never a diagnosis.
- The data export gains `body-measurements.csv` (measured_on, waist_cm, hip_cm, chest_cm, arm_cm, neck_cm, thigh_cm,
  note). Photos stay out, as the export spec says.

## Privacy of progress photos (top concern)

| Threat                          | Rule                                                                                                                                                                                                                                                                                                                                                         |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Someone else's photo URL        | Served only by `GET /weight/photos/{id}/image?size=thumb\|full` behind `auth` + `verified`; looked up with `$user->progressPhotos()->findOrFail()`, so another user's id (or a missing one) is a 404, never 403. No public disk, no `Storage::url`, no signed or temporary URLs, no download button.                                                         |
| Paths leaking                   | Props carry `id, takenOn, pose, width, height, version, weightKg, waistCm` only; `path` and `thumb_path` are `$hidden` on the model. File names are UUIDs (no date, no pose).                                                                                                                                                                                         |
| Caching (browser, SW, proxies)  | Image responses: `Cache-Control: private, no-store, max-age=0`, `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'`, `Cross-Origin-Resource-Policy: same-origin`, `Content-Disposition: inline`. The service worker keeps caching only `/build/assets/` and `/icons/`; a comment and a test stop `/weight/photos` ever joining. |
| EXIF / GPS                      | Stripped twice: the browser re-encodes (`prepareUpload` purpose `progress`: long side 1,600 px, quality 0.85), and the server decodes and re-encodes every upload with GD (turned upright from the EXIF orientation first; long side 1,600 px, quality 85, plus a 400 px thumbnail at 80). A direct POST with GPS EXIF stores none.                          |
| Fake or hostile files           | `mimetypes:image/jpeg,image/png,image/webp`, max 5 MB, each side 300–4,096 px (read from the header before decoding, so a decompression bomb is refused, not decoded); a file GD cannot decode → 422 "This photo could not be read. Try another one."                                                                                                        |
| Backups and disk copies         | Files are encrypted at rest with Laravel's encrypter (`Crypt::encryptString` on the JPEG bytes) and decrypted when served; backups hold ciphertext only. `APP_PREVIOUS_KEYS` keeps old photos readable after a key rotation; losing `APP_KEY` loses the photos (keep it in the password manager).                                                            |
| Storage location                | Always the private `local` disk (`storage/app/private`), folder `users/{id}/progress/`, independent of `LLM_PHOTO_DISK`.                                                                                                                                                                                                                                     |
| AI                              | Never. No LLM task, no `PhotoStore::dataUrl`, not in `InsightContext` or chat. An arch test forbids `ProgressPhoto` and `ProgressPhotoStore` in the Llm, Insights, Admin and Account modules. Admin shows no photo counts.                                                                                                                                   |
| Shoulder surfing / shared phone | Hide until tapped (default on); re-hide on page hide and idle; the app-switcher snapshot caveat is told in the helper text.                                                                                                                                                                                                                                  |
| Deletion                        | One photo: the model's `deleted` hook removes both files. All photos: password-confirmed. Account delete: rows go by FK cascade and a `User::deleted` hook removes `users/{id}/progress/`. A failed save removes the files it just wrote.                                                                                                                    |
| Export                          | Measurements yes, photos no.                                                                                                                                                                                                                                                                                                                                 |

## Non-goals

- Photo export or download, a before/after drag slider, photo editing or cropping, overlays.
- A password re-prompt to open the Photos tab (can come later as a setting).
- Measurements in the AI chat summary (the decision covers the weekly insight only); measurements do not count as a
  logged day for the insight's 3-day minimum.
- Imperial units; sites beyond the six; Asian waist cut-offs; body-fat estimates from measurements.

## Anti-goals

- A photo is never reachable by anyone but its owner, never cached, never sent to AI, never in a notification,
  preview, log line or export.
- Measurement and ratio wording never shames; the ratio is a screening marker, not a diagnosis.

## Approaches

- **Where it lives:** tabs on the Weight page, each its own route, vs one long page vs a new Body module and nav
  slot. Chosen: tabs with routes (Adam's decision); each tab loads only its own props and photos load only when
  opened. Code stays in `app/Modules/Weight` (the body module in practice).
- **Measurement table:** one wide row per day vs one row per site. Chosen: wide row; matches weight, simple merge,
  charts and CSV; a seventh site later is one column.
- **Photo files at rest:** plain JPEG vs Laravel-encrypted vs end-to-end with a user passphrase. Chosen: Laravel
  encryption in a new `ProgressPhotoStore` (meal and receipt storage untouched); a passphrase would lose everything
  when forgotten.
- **Re-encoding:** GD (bundled, already used by PHP here) vs Imagick. Chosen: GD; `ext-gd` and `ext-exif` become
  explicit Composer requirements, so a host without them fails at install, not at upload.

## Constraints

Existing stack and rules: Laravel module in `app/Modules/Weight`, Pest tests, WCAG 2.2 AA and the UI guide
(`.superpowers/sdd/designs/ui-guide.md`), English first with Malay parity (BM wording reviewed as the last pass),
PHPDoc, DTOs, every query scoped to the user with `findOrFail`, README, CHANGELOG and `docs/features/weight.md`
updated.

## Left to the builder

Chart sizes in the small multiples; the icon of the Body nav item (keep `Scale` unless a better lucide icon reads
clearly); the order of the Photos tab's sections below the grid.
