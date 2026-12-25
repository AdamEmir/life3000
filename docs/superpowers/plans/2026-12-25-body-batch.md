# Body batch Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn Weight into a "Body" section with Weight / Measurements / Photos tabs: body measurements with a
waist-to-height ratio, and private progress photos (hide until tapped, compare), plus measurements in the export and
the weekly insight.

**Architecture:** Everything lives in `app/Modules/Weight`. Measurements are a wide one-row-per-day table with a
merge-on-same-day save and a small summary service. Photos go through a new `ProgressPhotoStore` that re-encodes with
GD (EXIF gone, upright, 1,600 px + 400 px thumb), encrypts the bytes with Laravel's encrypter and keeps them on the
private `local` disk; one owner-scoped route serves them with no-store headers. The Vue side adds two pages, a tab
nav and a small reveal timer for hide-until-tapped.

**Tech Stack:** Laravel 13, PHP 8.5 (ext-gd, ext-exif), Inertia 3 + Vue 3.5 TS, Tailwind 4, shadcn-vue,
Chart.js/vue-chartjs, PostgreSQL, Pest, Vitest (`vp test`).

**Spec:** `docs/superpowers/specs/2026-12-25-body-batch-design.md`

**Branch:** `feat/body-batch` from `develop` (quick wins, reminders and food are merged; Task 6 extends the export, which now also has `water.csv`).

## Global Constraints

- English first; every new UI string goes into `lang/en.json` and `lang/ms.json` in the same task (the parity test
  needs both); new validation attributes go into `lang/en/validation.php` and `lang/ms/validation.php`. Task 6 is the
  final Malay wording pass. Nav rename: `"Body": "Body"` / `"Body": "Badan"`.
- WCAG 2.2 AA and `.superpowers/sdd/designs/ui-guide.md` for every UI task: 44 px targets (`min-h-11 min-w-11`),
  visible focus, status never by colour alone, no page scroll sideways at 360 px, reserved space for loading
  images, charts with an `aria-label` summary and an `sr-only` table, CSS tokens only (no raw hex).
- SweetAlert2 (`useConfirm`) for destructive confirms, naming the item, with specific labels; never `confirm()`.
- PHPDoc on every public method, model and DTO; DTOs are `final readonly` classes in `app/Modules/Weight/Data/`;
  props are DTOs, never arrays or models.
- Module layout: `app/Modules/Weight/{Models,Data,Enums,Http/Controllers,Http/Requests,Services}` and its
  `routes.php` (group `web`, `auth`, `verified`, prefix `weight`, name `weight.`). Ids are `int` route params with
  `whereNumber`.
- Every query goes through the user's relation; single rows with `findOrFail`, so another user's id is a 404.
- Photos: private `local` disk only, `users/{id}/progress/{uuid}.enc`; never `Storage::url`, signed or temporary
  URLs; never in props as paths; never passed to any Llm or Insights code; never cached.
- Time: "today" is `$user->today()`; app time zone stays UTC. Every test that depends on now freezes time
  (`$this->travelTo(...)`).
- Wording is neutral; the ratio is "a screening marker, not a diagnosis".
- Commit format `<type>: <short description>`; no AI attribution or `Co-Authored-By` lines.
- Checks before each commit: the task's tests, `php artisan test --compact`, `vendor/bin/phpstan`,
  `vendor/bin/pint`, `npx vp check --fix resources`, `npm run types:check`, `npx vp test`. After route changes:
  `php artisan wayfinder:generate --with-form`.
- Browser checks: done by the coordinator, never by an implementer subagent; one Playwright session, closed with
  `browser_close` when done; never in parallel with another agent.

## Review Focus

1. A direct POST (no browser re-encode) of a 4,097 × 300 PNG or a pixel bomb is refused with 422 before GD decodes it
   → Task 3 test `it refuses images too large to decode safely`.
2. Retaking the same date and pose leaves exactly one row and no orphaned files; a failed row write removes the files
   just written → Task 3 tests `it replaces a retake and removes the old files`, `it removes new files when the save
   fails`.
3. After an `APP_KEY` rotation (old key in `APP_PREVIOUS_KEYS`) existing photos still open → Task 3 test `it still
   serves photos after the app key is rotated`.
4. Waist 84.9 cm at 170 cm shows 0.50 and must say "Increased risk", not "Healthy range" → Task 1 test `it bands the
   ratio from the shown value`.
5. A pose with only one photo, or none, gives a hint instead of a broken compare → Task 5 test `returns null with
   fewer than two photos of the pose`.

---

### Task 1: Measurements backend

**Files:**

- Create: `database/migrations/2026_12_31_000001_create_body_measurements_table.php`: `id`, `user_id` FK
  `cascadeOnDelete`, `measured_on` date, `waist_cm`, `hip_cm`, `chest_cm`, `arm_cm`, `neck_cm`, `thigh_cm` each
  `decimal(4,1)` nullable, `note` string(255) nullable, timestamps; unique `(user_id, measured_on)`.
- Create: `app/Modules/Weight/Enums/MeasurementSite.php`: string enum in display order `Waist = 'waist'`,
  `Hip = 'hip'`, `Chest = 'chest'`, `Arm = 'arm'`, `Neck = 'neck'`, `Thigh = 'thigh'`; `column(): string`
  (`waist_cm` …); `min(): float` / `max(): float` (40/200, 50/200, 50/200, 15/70, 20/70, 25/100).
- Create: `app/Modules/Weight/Enums/WaistHeightBand.php`: `Low = 'low'`, `Healthy = 'healthy'`,
  `Increased = 'increased'`, `High = 'high'`; `static fromRatio(float $rounded): self` (< 0.40, < 0.50, < 0.60, else).
- Create: `app/Modules/Weight/Models/BodyMeasurement.php` (fillable the six columns, `measured_on`, `note`; casts
  `immutable_date:Y-m-d`, `decimal:1`) and `database/factories/BodyMeasurementFactory.php` (waist only, 70–110).
- Modify: `app/Models/User.php`: `bodyMeasurements(): HasMany`.
- Create: `app/Modules/Weight/Data/BodyMeasurementData.php` (`id`, `measuredOn`, `waistCm` … `thighCm` as `?float`,
  `note`; `static fromModel(BodyMeasurement)`), `SitePoint.php` (`date`, `cm`), `SiteSummary.php` (`site: string`,
  `latestCm: float`, `latestOn: string`, `changeCm: ?float`, `points: list<SitePoint>`), `WaistToHeight.php`
  (`ratio: float`, `band: WaistHeightBand`, `waistCm: float`, `measuredOn: string`).
- Create: `app/Modules/Weight/Services/MeasurementSummary.php`.
- Create: `app/Modules/Weight/Http/Requests/StoreBodyMeasurementRequest.php` (uses `NormalisesDecimalComma` on the six
  columns; each site `nullable|numeric|decimal:0,1|between:min,max`; `measured_on` `required|date|before_or_equal:`
  user today; `note` `nullable|string|max:255`; an `after()` hook adds "Enter at least one measurement." on
  `waist_cm` when all six are empty) and `UpdateBodyMeasurementRequest.php` (adds `Rule::unique('body_measurements',
  'measured_on')->where('user_id', …)->ignore(route id)`; `messages()` maps `measured_on.unique` to
  `__('You already have measurements for that day.')`).
- Create: `app/Modules/Weight/Http/Controllers/BodyMeasurementController.php`.
- Modify: `app/Modules/Weight/routes.php`: `GET measurements` → `index` (`weight.measurements.index`), `POST
  measurements` → `store`, `PUT measurements/{measurement}` → `update`, `DELETE measurements/{measurement}` →
  `destroy` (both `whereNumber`).
- Create: `resources/js/pages/weight/Measurements.vue` (placeholder: `Head` + `h1`; Task 2 fills it; needed because
  `inertia.testing.ensure_pages_exist` is on).
- Modify: `lang/en/validation.php`, `lang/ms/validation.php` (attributes `waist_cm` waist / pinggang, `hip_cm` hip /
  pinggul, `chest_cm` chest / dada, `arm_cm` arm / lengan, `neck_cm` neck / leher, `thigh_cm` thigh / peha);
  `lang/en.json`, `lang/ms.json` (toasts and messages below).
- Test: `tests/Feature/Weight/BodyMeasurementTest.php`

**Interfaces:**

- Produces: `User::bodyMeasurements()`; `MeasurementSite` (cases, `column()`, `min()`, `max()`);
  `MeasurementSummary::sites(Collection<int, BodyMeasurement> $inRange): list<SiteSummary>` (sites with at least one
  value, `MeasurementSite` order; `changeCm` = last − first value in range, 1 decimal, null with one value);
  `MeasurementSummary::waistToHeight(User $user): ?WaistToHeight` (latest non-null waist of all time ÷
  `profile.height_cm`, `round(…, 2)`, band from the rounded value; null without profile or waist);
  route names `weight.measurements.{index,store,update,destroy}`.
- Props of `weight/Measurements`: `entries` (paginated `BodyMeasurementData`, 30, newest first), `sites`, `range`
  (`WeightRange` value, unknown → `3m`), `ratio` (`?WaistToHeight`), `hasHeight: bool`, `today`.
- Store: race-safe merge with `createOrFirst(['measured_on' => …], $nonNullSites + note)`, then, when the row already
  existed, update only the sites sent non-null (and the note when filled). Toasts: "Measurements saved.",
  "Measurements updated.", "Measurements deleted.". Update replaces all six sites and the note as sent.

- [ ] **Step 1: Write the failing tests** (`travelTo('2026-12-25 04:00:00')`; user time zone
      `Asia/Kuala_Lumpur`, so today is 2026-12-25):
    - `it logs measurements`: POST `waist_cm '84,5'`, `hip_cm 98` → one row, waist `84.5`, hip `98.0`, others null;
      session toast message `Measurements saved.`.
    - `it merges a same-day save`: POST waist 84.5, then POST hip 98.0 (same date) → one row, waist 84.5, hip 98.0;
      then POST waist 84.0 → waist 84.0, hip still 98.0.
    - `it needs at least one site`: POST only `measured_on` → errors `['waist_cm' => 'Enter at least one
      measurement.']`; no row.
    - `it checks plausible ranges`: waist 33 → error `waist_cm`; waist 200.1 → error; arm 14.9 → error; neck 70.1 →
      error; thigh 100 → saved; waist 84.55 → error (one decimal).
    - `it refuses a future date`: `measured_on 2026-12-26` → error `measured_on` "The date can't be in the future.".
    - `it uses the user's today`: now `2026-12-24 17:00:00` UTC (25 Dec 01:00 local), `measured_on 2026-12-25` →
      saved.
    - `it edits and clears a site`: row waist 84.5 hip 98.0; PUT waist 84.0, hip empty → waist 84.0, hip null.
    - `it refuses moving onto a day that has measurements`: rows on 12-01 and 12-02; PUT the second to 12-01 →
      `['measured_on' => 'You already have measurements for that day.']`.
    - `it deletes own measurements and 404s for another user's`: DELETE own → gone; PUT and DELETE another user's
      id → 404, their row unchanged.
    - `it summarises each site over the range`: waist 2026-06-01 95.0, 2026-10-01 88.0, 2026-11-01 86.0,
      2026-12-20 84.5; hip 2026-11-01 99.0, 2026-12-20 98.0; GET `/weight/measurements` (3m) → `sites.0.site`
      `waist`, `latestCm` 84.5, `latestOn` `2026-12-20`, `changeCm` -3.5, 3 points; `sites.1.site` `hip`,
      `changeCm` -1.0; with `?range=all` waist `changeCm` -10.5; with `?range=1m` waist has 1 point, `changeCm` null.
    - `it computes the waist-to-height ratio`: height 170; latest waist 83.0 → `ratio` 0.49, band `healthy`; 67.0 →
      0.39 `low`; 102.0 → 0.6 `high`.
    - `it bands the ratio from the shown value`: height 170, waist 84.9 → `ratio` 0.5, band `increased`.
    - `it shows no ratio without height or waist`: no profile → `ratio` null, `hasHeight` false; profile, hip only →
      `ratio` null, `hasHeight` true.
    - `it keeps measurement routes behind web, auth and verified`: the four route names gather `web`, `auth`,
      `verified`; guest GET → login.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Weight/BodyMeasurementTest.php`. Expected: FAIL
      (route `weight.measurements.index` not defined).
- [ ] **Step 3: Implement** the migration, enums, model, factory, DTOs, service, requests, controller, routes,
      placeholder page and strings; run `php artisan wayfinder:generate --with-form`.
- [ ] **Step 4: Run** the file, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: body measurements with waist-to-height ratio`

### Task 2: Body tabs, nav rename and the Measurements page

**Files:**

- Modify: `resources/js/lib/navigation.ts`: `{ title: 'Body', href: weightIndex(), icon: Scale }` (was `'Weight'`).
- Create: `resources/js/components/weight/BodyTabs.vue`: `<nav :aria-label="$t('Body sections')">` with links
  Weight (`weight.index`), Measurements (`weight.measurements.index`), Photos (`weight.photos.index`, written as the
  path `/weight/photos` until Task 3 generates its action, then switched to the action); `aria-current="page"` on the
  current one; `prefetch` on Weight and Measurements only; same pill style as the range links.
- Modify: `resources/js/pages/weight/Index.vue`: `h1` "Body", `BodyTabs` under it, breadcrumbs
  `[{ title: 'Body', href: index() }]`; `Head` title stays "Weight".
- Modify: `resources/js/pages/weight/Measurements.vue`: h1 "Body" + `BodyTabs`; Log card ("Log measurements") with
  `MeasurementForm`; `HowToMeasure`; `WaistToHeightTile`; range links (1M / 3M / 1Y / All, as on Weight); grid of
  `SiteChart` (1 column under `sm`, 2 from `sm`); `MeasurementHistory`; empty state copy from the spec.
- Create: `resources/js/components/weight/MeasurementForm.vue` (props `today`, `entry?: BodyMeasurement`,
  `idPrefix`; waist, hip, chest, arm visible; "More sites" disclosure with neck, thigh, date, note; visible labels
  with "cm"; `inputmode="decimal"`; errors under each field with `aria-describedby` / `aria-invalid`;
  `focusFirstError`; `SaveButton` "Save" / "Saving…"), `HowToMeasure.vue` (a `Collapsible` with the spec's copy),
  `WaistToHeightTile.vue` (ratio, band label as text plus an icon, the marker sentence, the no-height link or the
  no-waist line), `SiteChart.vue` (one site; follows `WeightChart.vue`'s theme colours and tick spreading; line with
  area fill ≤ 20 %; under 4 points a stat line "84.5 cm on 20 Dec 2026" instead; `aria-label` summary "Waist went
  from 88.0 to 84.5 cm in this range." and an `sr-only` table with `scope` headers), `MeasurementHistory.vue` (rows
  "3 Dec 2026 · Waist 84.5 · Hip 98.0", edit `Sheet` with `MeasurementForm`, delete via `useConfirm`: title "Delete
  the measurements from :date?", confirm "Delete", cancel "Keep", `danger: true`).
- Modify: `resources/js/lib/format.ts`: `formatCm(value: number | string, locale: string): string` (exactly one
  decimal).
- Create: `resources/js/lib/measurements.ts`: `SITES: readonly MeasurementSite[]` (spec order),
  `PRIMARY_SITES = ['waist', 'hip', 'chest', 'arm']`, `cmChange(changeCm: number | null, locale: string): string`,
  `bandLabel(band: WaistHeightBand): string` (translation key).
- Modify: `resources/js/types/weight.ts`: `MeasurementSite`, `BodyMeasurement`, `SitePoint`, `SiteSummary`,
  `WaistHeightBand`, `WaistToHeight` matching Task 1's DTOs.
- Modify: `lang/en.json`, `lang/ms.json` (all strings above, the band labels, "Body" → "Badan", "Measurements" →
  "Ukuran", "Photos" → "Gambar", "Body sections" → "Bahagian badan", "More sites" → "Lagi bahagian").
- Test: `tests/js/lib/measurements.test.ts`, `tests/Feature/Weight/BodyTabsTest.php`

**Interfaces:**

- Consumes: Task 1 props and route actions (`BodyMeasurementController.{index,store,update,destroy}`).
- Produces: `BodyTabs.vue` (no props; reads the current URL), `formatCm`, `cmChange`, the TS types above.

- [ ] **Step 1: Write the failing tests:**
    - `tests/js/lib/measurements.test.ts`: `formatCm(84.5, 'en')` → `'84.5'`; `formatCm(84, 'en')` → `'84.0'`;
      `cmChange(-3.5, 'en')` → `'-3.5 cm'`; `cmChange(1, 'en')` → `'+1.0 cm'`; `cmChange(0, 'en')` → `'0.0 cm'`;
      `cmChange(null, 'en')` → `'–'`; `SITES` is `['waist','hip','chest','arm','neck','thigh']`.
    - `tests/Feature/Weight/BodyTabsTest.php` `it names the nav item Body in both languages`:
      `resources/js/lib/navigation.ts` contains `title: 'Body'` and not `title: 'Weight'`; `lang/en.json['Body']` is
      `Body`, `lang/ms.json['Body']` is `Badan`.
    - `it renders each Body tab`: GET `weight.index` → component `weight/Index`; GET `weight.measurements.index` →
      `weight/Measurements`.
- [ ] **Step 2: Run** `npx vp test tests/js/lib/measurements.test.ts` and `php artisan test --compact
      tests/Feature/Weight/BodyTabsTest.php`. Expected: FAIL (`formatCm` not exported; nav still "Weight").
- [ ] **Step 3: Implement** the nav rename, tabs, components, helpers, types and strings.
- [ ] **Step 4: Run** both tests, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Check in the browser** (the coordinator runs this, not a subagent): at 360 px and desktop, light and dark, EN and
      MS: Body is active in the bottom bar on all three tabs; log waist only, then hip only on the same day → one
      history row with both; the ratio tile with and without height; keyboard through form, "More sites", "How to
      measure", range links and history; no sideways scroll. `browser_close` at the end.
- [ ] **Step 6: Commit** `feat: body tabs and the measurements page`

### Task 3: Private progress photo storage and endpoints

**Files:**

- Modify: `composer.json`: require `"ext-gd": "*"`, `"ext-exif": "*"`; run `composer update --lock`.
- Create: `database/migrations/2026_12_31_000002_create_progress_photos_table.php`: `id`, `user_id` FK
  `cascadeOnDelete`, `taken_on` date, `pose` string(8), `path` string, `thumb_path` string, `width` and `height`
  unsigned small integers, timestamps; unique `(user_id, taken_on, pose)`.
- Create: `database/migrations/2026_12_31_000003_add_hide_progress_photos_to_users_table.php`: boolean
  `hide_progress_photos` default `true`.
- Modify: `app/Models/User.php`: `progressPhotos(): HasMany`; `hide_progress_photos` fillable, cast `boolean`, in
  the `@property` block.
- Create: `app/Modules/Weight/Enums/PhotoPose.php`: `Front = 'front'`, `Side = 'side'`, `Back = 'back'`.
- Create: `app/Modules/Weight/Models/ProgressPhoto.php` (fillable `taken_on`, `pose`, `path`, `thumb_path`, `width`,
  `height`; `#[Hidden(['path', 'thumb_path'])]`; casts `immutable_date:Y-m-d`, `PhotoPose`; `booted()` registers
  `deleted` → `ProgressPhotoStore::delete($path, $thumbPath)`) and `database/factories/ProgressPhotoFactory.php`.
- Create: `app/Modules/Weight/Data/StoredPhoto.php` (`path`, `thumbPath`, `width`, `height`),
  `ProgressPhotoData.php` (`id`, `takenOn`, `pose`, `width`, `height`, `weightKg: ?float`, `waistCm: ?float`),
  `ReadingsOnDate.php` (`weightKg: ?float`, `waistCm: ?float`).
- Create: `app/Modules/Weight/Exceptions/UnreadablePhoto.php`.
- Create: `app/Modules/Weight/Services/ProgressPhotoStore.php`.
- Create: `app/Modules/Weight/Services/NearestReadings.php`.
- Create: `app/Modules/Weight/WeightServiceProvider.php` (`boot`: `User::deleted(fn (User $u) =>
  app(ProgressPhotoStore::class)->deleteAllFor($u->id))`); Modify: `bootstrap/providers.php` (register it).
- Create: `app/Modules/Weight/Http/Requests/StoreProgressPhotoRequest.php` (`taken_on` `required|date|
  before_or_equal:` user today; `pose` `required`, `Rule::enum(PhotoPose::class)`; `photo` `required|file|
  mimetypes:image/jpeg,image/png,image/webp|max:5120|dimensions:min_width=300,min_height=300,max_width=4096,
  max_height=4096`), `DestroyAllProgressPhotosRequest.php` (`password` via `PasswordValidationRules::
  currentPasswordRules()`), `UpdatePhotoPrivacyRequest.php` (`hide_progress_photos` `required|boolean`).
- Create: `app/Modules/Weight/Http/Controllers/ProgressPhotoController.php` (`index`, `store`, `destroy`,
  `destroyAll`, `updatePrivacy`) and `ProgressPhotoImageController.php` (`show`).
- Modify: `app/Modules/Weight/routes.php`: `GET photos` → `index` (`weight.photos.index`); `POST photos` → `store`
  (`throttle:30,1`); `DELETE photos` → `destroyAll` (`weight.photos.destroy-all`); `PATCH photos/privacy` →
  `updatePrivacy` (`weight.photos.privacy`); `GET photos/{photo}/image` → `show` (`weight.photos.image`); `DELETE
  photos/{photo}` → `destroy` (`weight.photos.destroy`); ids `whereNumber`.
- Create: `resources/js/pages/weight/Photos.vue` (placeholder `Head` + `h1`; Task 4 fills it). Modify:
  `resources/js/components/weight/BodyTabs.vue` (Photos link uses the generated action, `:prefetch="false"`).
- Modify: `public/sw.js`: comment above `STATIC_PREFIXES`: "Never add /weight/photos (or any user upload) here:
  progress photos must never be cached." (no behaviour change, no `CACHE` bump).
- Modify: `lang/en.json`, `lang/ms.json` ("Photo saved.", "Photo deleted.", "All progress photos deleted.",
  "Setting saved.", "This photo could not be read. Try another one."); `lang/{en,ms}/validation.php` attributes
  `taken_on` date / tarikh, `pose` pose / posisi.
- Test: `tests/Feature/Weight/ProgressPhotoTest.php`, `tests/Feature/Weight/ProgressPhotoPrivacyTest.php`,
  `tests/Feature/PwaTest.php`

**Interfaces:**

- Produces:
    - `ProgressPhotoStore` (`const DISK = 'local'`, `MAX_SIDE = 1600`, `THUMB_SIDE = 400`, `QUALITY = 85`,
      `THUMB_QUALITY = 80`):
      `store(int $userId, UploadedFile $file): StoredPhoto` (throws `UnreadablePhoto`; reads EXIF `Orientation` with
      `exif_read_data` for JPEGs and rotates/flips first; never enlarges; writes `Crypt::encryptString` of each JPEG
      to `users/{id}/progress/{uuid}.enc`); `response(string $path): Response` (decrypts; headers `Content-Type:
      image/jpeg`, `Cache-Control: private, no-store, max-age=0`, `X-Content-Type-Options: nosniff`,
      `Content-Security-Policy: default-src 'none'`, `Cross-Origin-Resource-Policy: same-origin`,
      `Content-Disposition: inline`); `exists(string $path): bool`; `delete(?string ...$paths): void`;
      `deleteAllFor(int $userId): void` (the `users/{id}/progress` folder only).
    - `NearestReadings::forDates(User $user, list<string> $dates): array<string, ReadingsOnDate>` (weight and waist
      on the date or the nearest within 3 days, earlier wins a tie; one query per table).
    - `User::progressPhotos()`, `User::$hide_progress_photos`.
    - Props of `weight/Photos`: `photos: list<ProgressPhotoData>` (newest date first, then front, side, back),
      `hidePhotos: bool`, `today`.
    - Store flow: validate → `store()` → inside `try`: existing row for date + pose? update it with the new paths and
      delete its old files after the update; else create. On any `Throwable` after `store()`, delete the new files
      and rethrow. `UnreadablePhoto` → `ValidationException` on `photo` with the unreadable message.
    - `show`: `size` query `thumb` (default) or `full`, anything else 404; `findOrFail` through the relation; missing
      file → 404.

- [ ] **Step 1: Write the failing tests** (`Storage::fake('local')`, `travelTo('2026-12-25 04:00:00')`, user time
      zone `Asia/Kuala_Lumpur`). Test helper in the file: `jpegWithExif(int $width, int $height, int $orientation =
      1): UploadedFile` builds a GD JPEG and splices an APP1 segment after the SOI (`"Exif\0\0"`, little-endian TIFF
      header, IFD0 with Orientation `0x0112` and GPS IFD pointer `0x8825`, GPS IFD with `GPSLatitudeRef` `N` and
      `GPSLatitude` 3/1, 8/1, 2040/100); its first assertion is that `exif_read_data` on it returns
      `GPSLatitudeRef === 'N'` and the given `Orientation`. A `decryptStored(string $path): string` helper reads and
      decrypts a stored file.
    - `ProgressPhotoTest`:
        - `it stores a photo privately, re-encoded and without EXIF`: POST `jpegWithExif(2400, 3000)`, `taken_on
          2026-12-25`, `pose front` → redirect, one row with `width` 1280, `height` 1600; the path matches
          `#^users/{id}/progress/[0-9a-f-]{36}\.enc$#`; raw bytes do not start with `"\xFF\xD8"`; decrypted full is
          1280 × 1600 and thumb 320 × 400 (`getimagesizefromstring`); `exif_read_data` of the decrypted full has no
          `GPSLatitude` key.
        - `it turns a sideways photo upright`: `jpegWithExif(800, 1000, 6)` → stored `width` 1000, `height` 800.
        - `it refuses files that are not real images`: a text file named `x.jpg` → error `photo`; a JPEG header
          followed by random bytes that passes the type check → `['photo' => 'This photo could not be read. Try
          another one.']`; nothing on the disk.
        - `it refuses images too large to decode safely`: a 4,097 × 300 PNG → error `photo`; a 200 × 400 JPEG →
          error `photo`; a 6 MB file → error `photo`.
        - `it refuses a future date and an unknown pose`: `taken_on 2026-12-26` → error `taken_on`; `pose top` →
          error `pose`.
        - `it replaces a retake and removes the old files`: two POSTs for 2026-12-25 front → one row; the first
          path and thumb are missing, the second exist; `allFiles("users/{id}/progress")` has 2 files.
        - `it removes new files when the save fails`: `ProgressPhoto::creating(fn () => throw new
          RuntimeException)`; POST → 500; `allFiles("users/{id}/progress")` is empty.
        - `it serves a photo only to its owner`: GET `weight.photos.image` (thumb) → 200, body starts with
          `"\xFF\xD8"`, `Content-Type` `image/jpeg`, `Cache-Control` contains `no-store` and `private`,
          `X-Content-Type-Options` `nosniff`, `Content-Security-Policy` `default-src 'none'`,
          `Cross-Origin-Resource-Policy` `same-origin`; `?size=full` → 1280 × 1600; `?size=huge` → 404; another
          user → 404; guest → redirect to login.
        - `it answers 404 when the file is missing`.
        - `it still serves photos after the app key is rotated`: store a photo; set `app.previous_keys` to the old key
          and `app.key` to a new `base64:` key; `app()->forgetInstance('encrypter')` and
          `Crypt::clearResolvedInstances()`; GET image → 200 JPEG.
        - `it deletes one photo and its files`: DELETE own → row and both files gone; another user's id → 404.
        - `it deletes all photos with the password`: wrong password → error `password`, files remain; right
          password → no rows, no files under `users/{id}/progress`; another user's photo and files untouched.
        - `it deletes every progress file with the account`: DELETE `profile.destroy` with the password → no files
          under `users/{id}/progress`.
        - `it saves the hide setting`: a new user has `hide_progress_photos` true; PATCH false → false; PATCH `'x'` →
          error `hide_progress_photos`.
        - `it never sends file paths to the page`: GET `weight.photos.index` → component `weight/Photos`;
          `photos.0` has exactly the keys `id, takenOn, pose, width, height, weightKg, waistCm`; the page JSON
          contains neither `users/` nor `.enc`; `hidePhotos` true.
        - `it shows the weight and waist nearest each photo`: photo 2026-11-03; weights 2026-11-02 82.4 and
          2026-11-06 81.9; waist 2026-11-07 87.0 → `weightKg` 82.4, `waistCm` null; a weight on 2026-11-04 82.0 as
          well → tie between 11-02 and 11-04, `weightKg` 82.4.
        - `it keeps photo routes behind web, auth and verified`: the six route names gather `web`, `auth`,
          `verified`.
    - `ProgressPhotoPrivacyTest`: `arch('AI, insights, admin and export never touch progress photos')` →
      `expect(['App\Modules\Llm', 'App\Modules\Insights', 'App\Modules\Admin', 'App\Modules\Account'])->not->
      toUse([ProgressPhoto::class, ProgressPhotoStore::class])`.
    - `PwaTest` `it never caches progress photos`: `sw.js` contains `const STATIC_PREFIXES = ['/build/assets/',
      '/icons/'];` and contains no `'/weight` string.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Weight/ProgressPhotoTest.php
      tests/Feature/Weight/ProgressPhotoPrivacyTest.php tests/Feature/PwaTest.php`. Expected: FAIL (route
      `weight.photos.store` not defined).
- [ ] **Step 3: Implement** everything above with en + ms strings; run `php artisan wayfinder:generate --with-form`.
- [ ] **Step 4: Run** the files, the full suite and the checks. Expected: PASS.
- [ ] **Step 5: Commit** `feat: private progress photo storage`

### Task 4: Photos tab: add, grid, hide until tapped, full view, delete

**Files:**

- Modify: `resources/js/lib/prepareUpload.ts`: `purpose?: 'photo' | 'document' | 'progress'`; `SIZING.progress =
  { maxSide: 1600, quality: 0.85 }`; `imageSizing` accepts `'progress'`.
- Create: `resources/js/lib/photoReveal.ts`: `IDLE_MS = 60_000`; `createPhotoReveal(onChange: (revealed:
  ReadonlySet<number>) => void, idleMs = IDLE_MS): PhotoReveal` with `reveal(id: number)`, `isRevealed(id: number):
  boolean`, `activity()`, `hideAll()`, `dispose()`.
- Create: `resources/js/lib/progressPhotos.ts`: `groupByMonth(photos: ProgressPhoto[]): { month: string; photos:
  ProgressPhoto[] }[]` (`month` = `YYYY-MM`, newest first, input order kept inside a month);
  `imageUrl(id: number, size: 'thumb' | 'full')` via the Wayfinder action.
- Modify: `resources/js/types/weight.ts`: `PhotoPose`, `ProgressPhoto` (Task 3's DTO).
- Modify: `resources/js/pages/weight/Photos.vue`: h1 "Body" + `BodyTabs`; "Add photo" button; privacy note; the
  hide checkbox (`Checkbox` + `Label`, PATCHes `weight.photos.privacy`, toast "Setting saved.") with its helper text;
  tip; `ProgressPhotoGrid`; "Delete all progress photos" button opening `DeleteAllPhotosDialog`; empty state.
  Wires the reveal: `visibilitychange` (hidden) and `pagehide` → `hideAll()` and close the full view;
  `pointerdown` / `keydown` on `document` → `activity()`; `onBeforeUnmount` → `dispose()`.
- Create: `resources/js/components/weight/ProgressPhotoUpload.vue` (`Sheet`; date input max today; pose as a
  `fieldset` with `legend` "Pose" and three radio options; file input `accept="image/*"`; `prepareUpload(file,
  { purpose: 'progress' })`, `UploadError` reasons shown under the field; submit via Inertia `router.post` with
  `forceFormData`; "Saving…" while in flight; server errors under their fields).
- Create: `resources/js/components/weight/ProgressPhotoGrid.vue` (props `photos`, `hidden: boolean`, `revealed:
  ReadonlySet<number>`; emits `reveal(id)`, `open(photo)`; month headings via `formatDate(…, { month: 'long',
  year: 'numeric' })`; each tile reserves `aspect-ratio: width / height`; hidden → a `button` "Tap to show" with
  `aria-label` "Show :pose photo, :date" and no `img` in the DOM; shown → `<img loading="lazy" decoding="async"
  alt=":Pose photo, :date">` with the thumb URL inside a button that opens the full view).
- Create: `resources/js/components/weight/ProgressPhotoViewer.vue` (`Dialog`, full-size image, date and pose,
  "Delete photo" → `useConfirm` with the spec's copy, `danger: true`, then `router.delete` and close).
- Create: `resources/js/components/weight/DeleteAllPhotosDialog.vue` (`Dialog` with `PasswordInput`, copy from the
  spec, `router.delete(weight.photos.destroy-all, { password })`, error under the field; same pattern as
  `resources/js/components/DeleteUser.vue`).
- Modify: `lang/en.json`, `lang/ms.json` (every string above; poses "Front" / "Depan", "Side" / "Sisi", "Back" /
  "Belakang"; "Progress photos" → "Gambar kemajuan").
- Test: `tests/js/lib/photoReveal.test.ts`, `tests/js/lib/progressPhotos.test.ts`,
  `tests/js/lib/prepareUpload.test.ts`

**Interfaces:**

- Consumes: Task 3 routes (`ProgressPhotoController.{index,store,destroy,destroyAll,updatePrivacy}`,
  `ProgressPhotoImageController.show`) and props (`photos`, `hidePhotos`, `today`); `BodyTabs.vue`.
- Produces: `createPhotoReveal`, `groupByMonth`, `imageUrl`, `ProgressPhotoViewer.vue` (props `photo:
  ProgressPhoto | null`; emits `close`), the `ProgressPhoto` type, all used by Task 5.

- [ ] **Step 1: Write the failing tests** (Vitest, `vi.useFakeTimers()` for the reveal):
    - `photoReveal.test.ts`:
        - `reveals only the tapped photo`: `reveal(1)` → `isRevealed(1)` true, `isRevealed(2)` false; `onChange`
          called once with a set containing only 1.
        - `hides everything after a minute without activity`: `reveal(1)`; advance 59_999 ms → still revealed;
          advance 1 ms → not revealed, `onChange` got an empty set.
        - `activity restarts the idle clock`: `reveal(1)`; advance 50_000; `activity()`; advance 50_000 → revealed;
          advance 10_000 → hidden.
        - `hideAll hides at once`: `reveal(1)`, `reveal(2)`, `hideAll()` → both hidden; advancing 60_000 calls
          `onChange` no more.
        - `dispose stops the timer`: `reveal(1)`, `dispose()`, advance 60_000 → `onChange` not called again.
    - `progressPhotos.test.ts` `groups photos by month, newest first`: photos on 2026-12-03 (front, side),
      2026-11-03 (front) → `[{ month: '2026-12', photos: [front, side] }, { month: '2026-11', photos: [front] }]`.
    - `prepareUpload.test.ts` `sizes a progress photo to 1,600 px with quality 0.85`:
      `jpegAttempts(4032, 3024, imageSizing('progress'))[0]` → `{ width: 1600, height: 1200, qualities: [0.85, 0.7,
      0.55] }`.
- [ ] **Step 2: Run** `npx vp test tests/js/lib`. Expected: FAIL (modules not found / `'progress'` not a sizing).
- [ ] **Step 3: Implement** the helpers, page and components with en + ms strings.
- [ ] **Step 4: Run** `npx vp test`, the full PHP suite and the checks. Expected: PASS.
- [ ] **Step 5: Check in the browser** (the coordinator runs this, not a subagent): upload a HEIC or large JPEG from the picker;
      with hiding on, the network panel shows no image request before a tap; a shown photo hides after 60 s idle
      and when the tab is switched away and back; turn hiding off → thumbs load lazily; delete one (SweetAlert2
      names pose and date) and delete all (wrong then right password); 360 px, light and dark, EN and MS, keyboard
      only. `browser_close` at the end.
- [ ] **Step 6: Commit** `feat: progress photos tab with hide until tapped`

### Task 5: Compare progress photos

**Files:**

- Modify: `resources/js/lib/progressPhotos.ts`: `photosForPose(photos: ProgressPhoto[], pose: PhotoPose):
  ProgressPhoto[]` (oldest first); `defaultComparePair(photos: ProgressPhoto[], pose: PhotoPose): [ProgressPhoto,
  ProgressPhoto] | null` (oldest and newest of the pose; null with fewer than two).
- Create: `resources/js/components/weight/PhotoCompare.vue` (props `photos`, `hidden`, `revealed`; emits `reveal(id)`,
  `open(photo)`; a `Select` "Pose" listing poses that have photos; two `Select`s "Before" / "After" listing that
  pose's dates; `grid grid-cols-2 gap-3` of two `figure`s with the same aspect box (`object-contain`), each
  `figcaption`: date, ":kg kg" or "No weight within 3 days", "Waist :cm cm" or nothing; hidden → one button "Tap to
  show both" that reveals both ids; fewer than two → "Add another :pose photo on a later day to compare.").
- Modify: `resources/js/pages/weight/Photos.vue`: a "Compare" section above the grid, shown when there is at least
  one photo; tapping a compared photo opens `ProgressPhotoViewer`.
- Modify: `lang/en.json`, `lang/ms.json` ("Compare", "Pose", "Before", "After", "Tap to show both", "No weight within
  3 days", "Waist :cm cm", the fewer-than-two hint).
- Test: `tests/js/lib/progressPhotos.test.ts`

**Interfaces:**

- Consumes: Task 4's `ProgressPhoto` type, `imageUrl`, reveal set and `ProgressPhotoViewer.vue`; Task 3's
  `weightKg` / `waistCm` on each photo.
- Produces: `photosForPose`, `defaultComparePair`, `PhotoCompare.vue`.

- [ ] **Step 1: Write the failing tests** in `progressPhotos.test.ts` (photos: front 2026-12-03, 2026-10-03,
      2026-11-03; side 2026-12-03):
    - `lists a pose oldest first`: `photosForPose(photos, 'front')` dates → `['2026-10-03', '2026-11-03',
      '2026-12-03']`.
    - `compares the oldest and newest photo of a pose`: `defaultComparePair(photos, 'front')` dates →
      `['2026-10-03', '2026-12-03']`.
    - `returns null with fewer than two photos of the pose`: `'side'` → null; `'back'` → null.
- [ ] **Step 2: Run** `npx vp test tests/js/lib/progressPhotos.test.ts`. Expected: FAIL (`photosForPose` not
      exported).
- [ ] **Step 3: Implement** the helpers, the component and its place on the page with en + ms strings.
- [ ] **Step 4: Run** `npx vp test`, the full PHP suite and the checks. Expected: PASS.
- [ ] **Step 5: Check in the browser** (the coordinator runs this, not a subagent): compare two front photos at 360 px (two half
      columns, captions readable, no sideways scroll); change pose and dates by keyboard; one-photo pose shows the
      hint; hiding on → "Tap to show both". `browser_close` at the end.
- [ ] **Step 6: Commit** `feat: compare progress photos side by side`

### Task 6: Measurements in the export and weekly insight, docs

**Files:**

- Modify: `app/Modules/Account/Services/DataExport.php`: `'body-measurements.csv'` after `'weight.csv'`, columns
  `measured_on, waist_cm, hip_cm, chest_cm, arm_cm, neck_cm, thigh_cm, note`, ordered by `measured_on`, `id`.
- Create: `app/Modules/Insights/Data/SummarySite.php` (`site`, `latestCm: float`, `changeOver4WeeksCm: ?float`;
  JSON `site`, `latest_cm`, `change_over_4_weeks_cm`) and `SummaryMeasurements.php` (`sites: list<SummarySite>`,
  `waistToHeight: ?float`; JSON `sites`, `waist_to_height`).
- Modify: `app/Modules/Insights/Data/WeekSummary.php`: `public SummaryMeasurements $measurements` after `weight`;
  JSON key `measurements` between `weight` and `cars`.
- Modify: `app/Modules/Insights/Services/InsightContext.php` (`forWeek`): one query for the user's measurements dated
  `to − 34 days … to`; per `MeasurementSite` with a value: `latestCm` = newest value, `changeOver4WeeksCm` =
  `round(latest − newest value dated on or before to − 28 days, 1)` or null; `waistToHeight` = `round(latest waist /
  profile.height_cm, 2)` or null.
- Modify: `app/Modules/Llm/Tasks/GenerateWeeklyInsight.php` (`PROMPT`): add "Body measurements (cm) and
  waist_to_height belong to the weight area; describe them only as numbers and trends, never as a diagnosis."
- Modify: `README.md` (Features: the Weight row becomes "Body" with measurements, the ratio and private progress
  photos; Architecture tree line for `Weight/`; Security and privacy: a progress-photo bullet; Documentation row
  description), `CHANGELOG.md` (`[Unreleased]` → Added: measurements, ratio, progress photos, compare; Changed: nav
  "Weight" is now "Body"; measurements in the export and weekly insight), `docs/features/weight.md` (sections
  "Body tabs", "Measurements" with ranges, merge rule and ratio bands, "Progress photos" with the privacy table from
  the spec), `docs/features/insights.md` (the summary's `measurements` part).
- Modify: `lang/ms.json`: final Malay pass over every string added in Tasks 1–5 (natural Malaysian wording, same
  placeholders).
- Test: `tests/Feature/Account/DataExportTest.php`, `tests/Feature/Insights/InsightContextTest.php`,
  `tests/Feature/Llm/InsightTasksTest.php`

**Interfaces:**

- Consumes: `User::bodyMeasurements()`, `MeasurementSite` (Task 1).
- Produces: `WeekSummary::$measurements`; `body-measurements.csv`.

- [ ] **Step 1: Write the failing tests:**
    - `DataExportTest`: add `'body-measurements.csv'` to `EXPORT_FILES` (now ten); `it exports body measurements`
      (time frozen as the file does): a row 2026-12-20 waist 84.5, note `After run` → `body-measurements.csv`
      header is `measured_on,waist_cm,hip_cm,chest_cm,arm_cm,neck_cm,thigh_cm,note` and a line starts with
      `2026-12-20,84.5,,,,,,`; `it never exports progress photos`: with a stored progress photo, no file name
      contains `photo` and no CSV contains `progress` or `.enc`; extend `does not leak another user's …` with
      another user's measurement note.
    - `InsightContextTest`: `it summarises body measurements` (beforeEach data; profile `height_cm` 170):
      measurements 2026-11-01 waist 95.0 (outside), 2026-11-20 waist 87.0 hip 99.0, 2026-12-10 neck 38.0,
      2026-12-18 waist 85.5, 2026-12-19 hip 98.5 → `forWeek(…, 2026-12-14)->measurements` equals `new
      SummaryMeasurements([new SummarySite('waist', 85.5, -1.5), new SummarySite('hip', 98.5, -0.5), new
      SummarySite('neck', 38.0, null)], 0.5)`; update `sends the week to the model with snake_case keys` to keys
      `['week', 'targets', 'days', 'previous_4_weeks', 'weight', 'measurements', 'cars']`; `says what is missing
      for a new user` adds `measurements` equal to `new SummaryMeasurements([], null)`; `never includes food names
      or another user data` adds another user's measurement and still equals `$before`; `keeps the summaries small`
      still passes.
    - `InsightTasksTest` `it tells the weekly insight how to use measurements`:
      `GenerateWeeklyInsight::PROMPT` contains `waist_to_height` and `never as a diagnosis`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Account/DataExportTest.php
      tests/Feature/Insights/InsightContextTest.php tests/Feature/Llm/InsightTasksTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the export file, DTOs, context and prompt line.
- [ ] **Step 4: Check on the real model:** with a local user that has a week of meals, weights and measurements, run
      `php artisan llm:smoke --insight --user=<id> > storage/logs/llm-smoke-body.txt 2>&1`; mask URLs, IPs and
      hosts before showing anything; never read `OLLAMA_*` values. Expected: an observation uses the measurement
      numbers without a diagnosis; report the timing.
- [ ] **Step 5: Commit** `feat: measurements in the data export and weekly insight`
- [ ] **Step 6: Update** README, CHANGELOG, `docs/features/weight.md`, `docs/features/insights.md` and the Malay pass.
- [ ] **Step 7: Run** `CI=true composer ci:check`. Expected: exit 0.
- [ ] **Step 8: Commit** `docs: body measurements and progress photos`
