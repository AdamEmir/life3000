<div align="center">

# Life3000

**A personal life log for everyday people: weight, meals and car servicing in one installable app.**

English · Bahasa Melayu · Mobile-first PWA

[![tests](https://github.com/AdamEmir/life3000/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/AdamEmir/life3000/actions/workflows/tests.yml)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)
![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Vue 3.5](https://img.shields.io/badge/Vue-3.5-4FC08D?logo=vuedotjs&logoColor=white)
![Inertia 3](https://img.shields.io/badge/Inertia-3-9553E9)
![Tailwind CSS 4](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-4169E1?logo=postgresql&logoColor=white)
![Tested with Pest](https://img.shields.io/badge/tested_with-Pest-F28D1A)
![PHPStan level 7](https://img.shields.io/badge/PHPStan-level_7-2A5EA7)

</div>

<p align="center">
  <img src="docs/screenshots/today-mobile.png" alt="Today page on a phone: daily calorie and macro targets and the latest weight" width="230">
  <img src="docs/screenshots/weight-mobile-dark-ms.png" alt="Weight page on a phone in dark mode and Bahasa Melayu" width="230">
  <img src="docs/screenshots/edit-entry-mobile.png" alt="Editing a weight entry in the bottom sheet" width="230">
  <img src="docs/screenshots/car-mobile.png" alt="Car page on a phone: odometer update and services due, most urgent first" width="230">
</p>

---

## Contents

- [About](#about)
- [Features](#features)
- [Roadmap](#roadmap)
- [Tech stack](#tech-stack)
- [Architecture](#architecture)
- [Getting started](#getting-started)
- [Configuration](#configuration)
- [Testing and quality](#testing-and-quality)
- [Deployment](#deployment)
- [Conventions](#conventions)
- [Security and privacy](#security-and-privacy)
- [Documentation](#documentation)
- [License](#license)

## About

Life3000 helps people keep track of the recurring parts of their life without spreadsheets: how their weight is
trending, what they eat against a daily target, and when the car is next due for a service. It is built for phones
first and installs to the home screen as a Progressive Web App, while the same app works on a desktop browser.

AI logging (M5) removes typing: describe or photograph a meal to get its calories and macros, or scan a workshop
receipt to create a service record. AI output is always shown as an editable draft and never saved without the
user's confirmation. Reminders (M6) send a push notification when a car service is due, plus optional nudges to log your weight and food. Insights (M7) write a weekly summary of your food, weight and car logs and let you chat about them.

## Features

Milestones 1–7 (foundation, weight, vehicles, nutrition, AI logging, reminders and insights) are complete.

| Area                         | What it does                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Accounts**                 | Sign-up with email verification, password reset, two-factor authentication and passkeys.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| **Language and region**      | English and Bahasa Melayu throughout, including validation messages and emails. Each user has a language and a time zone, so "today" is always the user's own day.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| **Today**                    | What you ate today against your daily calorie, protein, carb and fat targets, the latest weight and the 7-day change, the next car service, with a setup prompt for new users. A logging streak and a Monday-to-Sunday week strip show the days you logged a meal, and a water row logs glasses against a daily goal.                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| **Body profile and targets** | Height, birth date, sex, activity level and goal produce daily targets using the Mifflin-St Jeor equation. Every target can be overridden by hand.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| **Body**                     | Weight, measurements and progress photos on one page (Weight / Measurements / Photos tabs). Weight: one entry per day with optional body fat and a note, a trend chart with a 7-day moving average, a goal line, 1M / 3M / 1Y / All ranges and an editable history; with a goal set, a line says when you should reach it at your current pace. Measurements: waist, hip, chest, arm, neck and thigh in cm with charts and the waist-to-height ratio (a screening marker, not a diagnosis). Photos: private front, side and back photos, encrypted, hidden until tapped, never sent to AI or exported, with a side-by-side compare. See [`docs/features/weight.md`](docs/features/weight.md).                                                                |
| **Food**                     | Log meals as a list of foods with kcal and macros, and see each day (and the days before it) as a kcal ring and macro bars against your targets. The "Log food" sheet starts small: tap one of your usual meals for that meal type ("Eat these again", from the last 30 days), or pick from your My foods and past foods as you type; each food is a compact line, with Save (and the live total) on the right. "More nutrients" adds up sugar, added sugar, fibre and sodium against WHO-based limits. Food → Trends charts calories and protein over 7, 30 or 90 days with averages per logged day. Water is logged by the glass (see [`docs/features/water.md`](docs/features/water.md)). See [`docs/features/nutrition.md`](docs/features/nutrition.md). |
| **Car**                      | Cars with odometer readings, a service catalogue and per-car schedules. Shows what is due next by km or date (whichever comes first), with an estimated date from your km per day, plus a service history with costs in ringgit. Each car can hold a road tax expiry date, with a status badge and a "Renewed" shortcut.                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| **AI logging**               | Describe or photograph a meal to fill the food form (a photo can carry a note, like "half the rice"), or photograph a workshop receipt to fill a service record. Photos can be any common image format (HEIC included) or a PDF. Pressing Estimate closes the form: the AI works in the background ("Analysing food…" under the meal) and the meal is saved by itself when it answers; open it to check or change it. "Fix with AI" corrects a meal estimate from a typed note, and each AI food can explain its numbers. See [`docs/features/llm.md`](docs/features/llm.md).                                                                                                                                                                                |
| **Reminders**                | A bell in the header lists every car service, road tax and weekly insight reminder, newest first, even when push is off. Web push goes to the devices you choose, plus optional daily nudges to log your weight or food, or to drink water when you are under half your goal, at a time you pick. Quiet hours (22:00 to 07:00 by default, yours to change or turn off) keep all of them quiet. Tapping one opens the page. See [`docs/features/reminders.md`](docs/features/reminders.md).                                                                                                                                                                                                                                                                   |
| **Insights**                 | A weekly AI summary of last week's food, weight and car logs (needs logs on at least 3 days), earlier weeks, and a chat to ask about your own data. A card on Today links to it, and a push says when it is ready. The AI never sees meal names, and its text is shown as plain text. See [`docs/features/insights.md`](docs/features/insights.md).                                                                                                                                                                                                                                                                                                                                                                                                          |
| **Admin**                    | Owner-only pages for AI usage and settings, users (disable and enable) and app health (queue, failed jobs, push failures, scheduler). Made with `php artisan admin:grant`. See [`docs/features/admin.md`](docs/features/admin.md).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| **Mobile-first UI**          | Bottom tabs on phones and a sidebar on desktop, light and dark themes, motion that respects _reduce motion_, and WCAG 2.2 AA targets.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| **Your data**                | Settings → Your data downloads everything you logged as one ZIP of eleven spreadsheets (CSV, opens in Excel): meals, My foods, weight, body measurements, body profile, cars, odometer, services, service schedules, reminders and water. It asks for your password first. Progress photos, meal and receipt photos, AI text, passwords, 2FA, passkeys and push keys are never included.                                                                                                                                                                                                                                                                                                                                                                     |
| **Installable PWA**          | Web app manifest, service worker and offline page. Long-press the home-screen icon for shortcuts: Log food, Log weight and Today. Pages and user data are never cached on the device.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| **Landing page**             | What Life3000 does, with screenshots and install steps, in English or Bahasa Melayu (guests can switch).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |

<p align="center">
  <img src="docs/screenshots/weight-desktop.png" alt="Weight page on desktop with the trend chart and a saved confirmation" width="760">
</p>

## Roadmap

| Milestone | Scope                                                                                           | Status                                                                                                               |
| --------- | ----------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| M1        | Foundation: auth, EN/BM, time zones, app shell, PWA, body profile and targets, Today            | ✅ Done                                                                                                              |
| M2        | Weight log, trend chart, history                                                                | ✅ Done                                                                                                              |
| M3        | Vehicles: odometer, service schedules, service records, next service due by km or date          | ✅ Done                                                                                                              |
| M4        | Nutrition: meals, food items, saved foods, daily totals against targets                         | ✅ Done                                                                                                              |
| M5        | LLM layer: meal from text, meal from photo, receipt scan (provider-agnostic, OpenAI-compatible) | ✅ Done                                                                                                              |
| M6        | Reminders: web push for services due and optional logging nudges                                | ✅ Done (the real-device push test is still pending, see [`docs/features/reminders.md`](docs/features/reminders.md)) |
| M7        | Insights: weekly summary and chat over your own data                                            | ✅ Done (the real-server smoke test is run by hand, see [`docs/features/insights.md`](docs/features/insights.md))    |

The full product design is in [`docs/superpowers/specs/2026-12-21-life3000-design.md`](docs/superpowers/specs/2026-12-21-life3000-design.md).

## Tech stack

| Layer    | Technology                                                                                                                                                    |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Backend  | [Laravel 13](https://laravel.com) on PHP 8.5, [Fortify](https://laravel.com/docs/fortify) with passkeys                                                       |
| Frontend | [Inertia 3](https://inertiajs.com), [Vue 3.5](https://vuejs.org) (`<script setup lang="ts">`), [Wayfinder](https://github.com/laravel/wayfinder) typed routes |
| UI       | [Tailwind CSS 4](https://tailwindcss.com), [shadcn-vue](https://www.shadcn-vue.com) on Reka UI, Lucide icons, SweetAlert2 dialogs, vue-sonner toasts          |
| Charts   | Chart.js 4 via vue-chartjs                                                                                                                                    |
| i18n     | [laravel-vue-i18n](https://github.com/xiCO2k/laravel-vue-i18n): one set of `lang/*.json` files shared by PHP and Vue                                          |
| Database | PostgreSQL (Supabase-compatible)                                                                                                                              |
| Tooling  | Vite+ (`vp`), TypeScript 5.9, Pest 5, Larastan (PHPStan level 7), Pint                                                                                        |

> TypeScript stays on 5.9 because TypeScript 7 breaks `vue-tsc` and the build.

## Architecture

The full rules are in [`docs/architecture.md`](docs/architecture.md).

Features live in self-contained modules under `app/Modules`, each with its own routes, models, requests, DTOs and
services. `App\Modules\ModuleServiceProvider` loads each module's `routes.php`, and every module declares its own
middleware.

```
app/
├── Modules/
│   ├── Profile/        body profile, daily targets (TargetCalculator)
│   │   ├── Data/  Enums/  Http/  Models/  Services/
│   │   └── routes.php
│   ├── Nutrition/      meals, foods, saved foods, daily totals (DailyTotals, FoodDiary, MealWriter)
│   │   └── …same layout
│   ├── Reminders/      web push devices, preferences, the dispatcher (ReminderSource classes live in each module's Reminders/)
│   │   └── …same layout
│   ├── Vehicles/       cars, odometer, service catalogue, schedules, records (NextServiceCalculator)
│   │   └── …same layout, plus Rules/
│   └── Weight/         weight entries, body measurements, progress photos (ProgressPhotoStore), 7-day trend (WeightTrend)
│       └── …same layout
├── Data/               shared DTOs (e.g. AuthUser)
└── Http/Controllers/   Today, settings
resources/js/
├── pages/              Inertia pages (Dashboard = Today, weight/, nutrition/, vehicles/, settings/)
├── components/         app components + shadcn-vue ui/
├── composables/        useConfirm, motion helpers, …
└── lib/                navigation (shared by sidebar and bottom tabs), formatting
lang/                   en.json, ms.json + PHP validation/auth/password files
public/                 manifest.webmanifest, sw.js, offline.html, icons/
```

Some design rules apply across the app:

- **Ownership by relation.** User data is always reached through the signed-in user's relations, for example
  `$request->user()->weightEntries()->findOrFail($id)`, so another user's id returns 404.
- **DTOs at the boundary.** Page props are readonly DTOs serialised as camelCase. Form fields posted back stay
  snake_case to match columns and validation attributes.
- **Time zones.** The app runs in UTC. `User::today()` gives the date in the user's own time zone, and validation,
  defaults and ranges all use it.
- **Idempotent writes.** A unique `(user_id, measured_on)` index plus `updateOrCreate` means a double-tapped Save
  can't create duplicates.

## Getting started

### Prerequisites

- PHP 8.5 with the `pdo_pgsql` and `intl` extensions, and Composer 2
- Node.js 26 and npm
- PostgreSQL (developed on 18)
- [Laravel Herd](https://herd.laravel.com) (recommended) or any local PHP server

### Install

```bash
git clone git@github.com:AdamEmir/life3000.git
cd life3000

createdb life3000
createdb life3000_test

cp .env.example .env            # set DB_USERNAME / DB_PASSWORD for your Postgres
composer install
php artisan key:generate
php artisan webpush:vapid      # once: writes the VAPID keys for push to .env; never change them afterwards
cp .env .env.testing            # then set DB_DATABASE=life3000_test

npm ci
php artisan migrate
php artisan wayfinder:generate --with-form
npm run build

php artisan admin:grant you@example.com   # after you have registered: makes you the admin
```

### Run

```bash
composer dev                    # app server, queue worker and Vite with hot reload
```

With Herd, the site is served at `http://life3000.test`. Service workers and Inertia history encryption need a secure
context, so to test the PWA locally, enable HTTPS with `herd secure life3000` and set `APP_URL` to `https://`.

AI estimates run in the queue, so the queue listener started by `composer dev` must be running (in production:
`php artisan queue:work --tries=1 --timeout=170`). Without `OLLAMA_BASE_URL` the AI features are hidden in production; in
local development `LLM_DRIVER=fake` answers with canned results.

Push reminders need a production build: the service worker registers only in production builds, so under `composer dev`
"Turn on for this device" cannot work (use `npm run build`). They also need `https` and `VAPID_SUBJECT=mailto:…`
(Apple requires it). `composer dev` runs the queue listener but not the scheduler: run `php artisan schedule:work`, or
`php artisan reminders:dispatch` for one pass. See [`docs/features/reminders.md`](docs/features/reminders.md).

With `MAIL_MAILER=log`, verification and password-reset links are written to `storage/logs/laravel.log`.

## Configuration

These are the settings beyond Laravel's defaults:

| Variable          | Purpose                                                                                                                                                                                               |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_URL`         | Public URL. Use `https://` in every non-local environment.                                                                                                                                            |
| `DB_*`            | PostgreSQL connection. For Supabase, use the Supavisor session pooler on port 5432.                                                                                                                   |
| `TRUSTED_PROXIES` | `*` or a comma-separated list of proxy IPs/CIDRs. Required behind a load balancer or reverse proxy so HTTPS is detected.                                                                              |
| `MAIL_*`          | Outgoing mail for verification and password reset. Mail is sent in the user's language.                                                                                                               |
| `OLLAMA_*`        | The AI server (`BASE_URL`, `USERNAME`, `PASSWORD`, `MODEL`, `TIMEOUT_MS`). Unset: the AI features are hidden.                                                                                         |
| `VAPID_*`         | `VAPID_SUBJECT` (`mailto:` address, required by Apple), `VAPID_PUBLIC_KEY` and `VAPID_PRIVATE_KEY`. Created once by `php artisan webpush:vapid`. Unset: push is unavailable.                          |
| `LLM_*`           | `LLM_DRIVER`, `LLM_FAKE_DELAY_MS`, `LLM_MAX_TOKENS`, `LLM_REASONING_EFFORT` and a model per task (`LLM_MODEL_INSIGHTS`, `LLM_MODEL_CHAT` for M7). See [`docs/features/llm.md`](docs/features/llm.md). |

## Testing and quality

```bash
php artisan test            # Pest; runs against life3000_test
composer lint:check         # Pint
composer types:check        # Larastan, PHPStan level 7
npm run check               # format + lint (Vite+), then the JS tests
npm run test:js             # JS tests only (vp test, built on Vitest)
npm run test:js:watch       # JS tests, re-run on save
npm run types:check         # vue-tsc
npm run build               # production build
```

`composer ci:check` runs everything above except the build.

**JS tests** cover the browser-side logic in `resources/js/lib` (upload preparation, chat text, portions, nutrition
parsing, the optimistic weight update). They live in `tests/js/`, mirroring `resources/js/` (`tests/js/lib/*.test.ts`),
import from `vite-plus/test` (not `vitest`), and run in Node, so a module that touches `window` or `document` on import
fails, which keeps it safe for SSR. Run one file with `npx vp test tests/js/lib/portion.test.ts`. A future component
test that needs a DOM can add `happy-dom` and start with a `// @vitest-environment happy-dom` comment.

The suite has two safety rails:

- **Database guard.** Tests refuse to run unless the configured database name ends in `_test`, so a missing
  `.env.testing` can never wipe a development or production database.
- **Translation parity.** A test fails when a key exists in English but not in Malay.

## Deployment

A production checklist:

1. Serve over **HTTPS** and set `APP_ENV=production`, `APP_DEBUG=false`, and an `https://` `APP_URL`.
2. Set `TRUSTED_PROXIES` when running behind a proxy or load balancer.
3. Build and cache:
    ```bash
    composer install --no-dev --optimize-autoloader
    npm ci && npm run build
    php artisan migrate --force
    php artisan config:cache && php artisan route:cache && php artisan view:cache
    ```
4. Generate the VAPID keys once per environment with `php artisan webpush:vapid` and keep them (changing them
   disconnects every registered device), and set `VAPID_SUBJECT`.
5. Run a queue worker (`php artisan queue:work --tries=1 --timeout=170`; it also sends the push reminders) and the
   scheduler (`php artisan schedule:run` every minute). The scheduler prunes AI drafts (typed text, results, unsaved
   photos), the reminder log, AI call logs (90 days) and push failures (30 days) daily, and sends reminders every 15 minutes.

**Supabase.** Supabase works as the PostgreSQL database while Laravel keeps authentication. Connect through the
Supavisor session pooler on port 5432. Supabase Storage is S3-compatible and can hold meal and receipt photos
through Laravel's `s3` disk from M5.

## Conventions

- **Branches and releases** follow [`docs/git-workflow.md`](docs/git-workflow.md): work branches merge into
  `develop`, and `main` moves only on a tagged release. Changes are listed in [`CHANGELOG.md`](CHANGELOG.md).
- **Commits** use `<type>: <short description>`, where type is `feat`, `fix`, `refactor`, `docs`, `chore` or `test`.
- **Strings** go through `__()` in PHP and `$t()` in Vue, with the key in both `lang/en.json` and `lang/ms.json`.
- **PHP** uses PHP 8.5 idioms, readonly DTOs and enums, has PHPDoc on public methods, and must pass Larastan
  level 7 and Pint.
- **UI** uses shadcn-vue components and SweetAlert2 for confirmations, never native `confirm()` or `alert()`. Pages
  must meet WCAG 2.2 AA in light and dark mode, at 390 px and desktop widths.
- **Tests** are Pest feature tests for every endpoint, including an ownership test, unit tests for calculators, and
  `vp test` (Vitest) tests for the plain TS logic in `resources/js/lib`.

## Security and privacy

- Health data is private to its owner. Every query is scoped to the signed-in user.
- The service worker caches only hashed build assets, icons and the offline page. It never caches HTML or Inertia
  responses, so a shared phone does not keep another person's pages.
- On HTTPS, Inertia history state is encrypted and cleared on logout, so the Back button cannot rebuild the previous
  user's pages.
- Progress photos are re-encoded (location data stripped), encrypted with `APP_KEY` on the private disk, served only to
  their owner, never cached, never sent to AI and never exported. **Back up `APP_KEY`**: without it the photos cannot
  be opened, and a rotated key must stay in `APP_PREVIOUS_KEYS`. Deleting an account removes its photos.
- Secrets live only in `.env`, which is never committed.

To report a security issue, contact the maintainer privately rather than opening a public issue.

## Documentation

| Document                                                               | Contents                                               |
| ---------------------------------------------------------------------- | ------------------------------------------------------ |
| [`docs/architecture.md`](docs/architecture.md)                         | Structure, rules for new code, decisions               |
| [`docs/features/weight.md`](docs/features/weight.md)                   | Body: weight, measurements, progress photos, privacy   |
| [`docs/features/nutrition.md`](docs/features/nutrition.md)             | Meals, saved foods, how daily totals are read          |
| [`docs/features/llm.md`](docs/features/llm.md)                         | AI estimates: the draft flow, limits, photos           |
| [`docs/features/insights.md`](docs/features/insights.md)               | Weekly insights and chat: flow, safety, settings       |
| [`docs/features/admin.md`](docs/features/admin.md)                     | Admin area: AI usage and settings, users, app health   |
| [`docs/features/vehicles.md`](docs/features/vehicles.md)               | Cars, service schedules, the next-due rule             |
| [`docs/features/reminders.md`](docs/features/reminders.md)             | Push reminders: engine, setup, security, adding a type |
| [`docs/features/profile-targets.md`](docs/features/profile-targets.md) | Body profile and target formula                        |
| [`docs/features/ui-motion.md`](docs/features/ui-motion.md)             | Motion tokens, effects and reduced-motion behaviour    |
| [`docs/git-workflow.md`](docs/git-workflow.md)                         | Branches, releases and versioning                      |
| [`CHANGELOG.md`](CHANGELOG.md)                                         | Change history                                         |
| [`docs/releases/`](docs/releases/)                                     | Release notes                                          |
| [`docs/superpowers/specs/`](docs/superpowers/specs/)                   | Product design                                         |
| [`docs/superpowers/plans/`](docs/superpowers/plans/)                   | Milestone implementation plans                         |

## License

Copyright © 2026 Adam Emir. All rights reserved. No license is granted to use, copy or distribute this code
without written permission.
