# Life3000

A mobile-first life log for regular people, installable as a PWA, in English and Bahasa Melayu. Milestones 1-2
(foundation and weight) are built; food and car service follow. Design: `docs/superpowers/specs/2026-12-21-life3000-design.md`.

## Features (M1-M2)

- Sign-up with email verification, password reset, two-factor auth and passkeys (Laravel starter kit).
- English and Malay UI, switchable in Preferences (one `lang/en.json` / `lang/ms.json` shared by PHP and Vue).
- Light and dark mode; sidebar on desktop, bottom tabs on phones.
- Body profile and daily kcal / protein / carbs / fat targets (Mifflin-St Jeor, editable).
- Weight log with one entry per day, 7-day average chart (1M / 3M / 1Y / All) and goal line.
- Today page with targets, latest weight and 7-day change.
- Installable PWA: manifest, service worker, offline page. The service worker never caches pages.

Feature notes: `docs/features/weight.md`, `docs/features/profile-targets.md`.

## Stack

Laravel 13 (^13.17) on PHP 8.5 (^8.3 required) · Inertia 3 · Vue 3.5 with `<script setup lang="ts">` · Tailwind 4 ·
shadcn-vue (Reka UI) · Vite+ · Wayfinder · Fortify with passkeys · Chart.js via vue-chartjs · SweetAlert2 ·
laravel-vue-i18n · Pest 5 · Larastan · Pint · PostgreSQL · Node 26.

TypeScript is pinned to 5.9: TypeScript 7 breaks vue-tsc.

## Module layout

```
app/Modules/
  Profile/   body stats, daily targets (Data/, Enums/, Http/, Models/, Services/, routes.php)
  Weight/    weight entries, trend (same layout)
app/Http/Controllers/TodayController.php   Today page
resources/js/pages/                        Vue pages (Dashboard = Today, weight/, settings/)
resources/js/lib/navigation.ts             sidebar and bottom tabs share one list
```

Every query of user data goes through the owner relation (`$request->user()->weightEntries()->findOrFail($id)`),
so another user's id is a 404. Future modules (Vehicles, Nutrition, ...) follow the same layout.

## Local setup

Needs PHP 8.5, Node 26, Composer and PostgreSQL on `localhost:5432` (user `adamemir`, no password). The site is served
by Laravel Herd at `http://life3000.test`.

```bash
createdb life3000
createdb life3000_test
cp .env.example .env          # APP_NAME=Life3000, DB_DATABASE=life3000, MAIL_MAILER=log
composer install
php artisan key:generate
cp .env .env.testing          # then set DB_DATABASE=life3000_test (keeps the same APP_KEY)
npm ci
php artisan migrate
npm run build                 # or: composer dev  (server, queue, Vite)
```

With `MAIL_MAILER=log`, verification links land in `storage/logs/laravel.log`.
`composer setup` runs the install steps in one go.

## Tests and checks

```bash
php artisan test        # Pest 5, uses life3000_test
composer lint:check     # Pint
composer types:check    # Larastan
npm run check           # format + lint
npm run types:check     # vue-tsc (run `php artisan wayfinder:generate --with-form` first on a fresh checkout)
npm run build
```

## Production behind a proxy

Set `TRUSTED_PROXIES` in `.env` to `*` (trust the calling proxy) or a comma separated list of IPs/CIDRs. Without it a
reverse proxy's `X-Forwarded-Proto` is ignored, `$request->secure()` stays false and Inertia history encryption (secure
requests only) is off. It is read through `config/trustedproxy.php`, so it survives `php artisan config:cache`.

## Translations

Every user-facing string goes through `__('...')` (PHP) or `$t('...')` (Vue), with the key in both `lang/en.json` and
`lang/ms.json`, sorted alphabetically. `tests/Unit/TranslationParityTest.php` fails when a key is missing in Malay.

## PWA

`public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`, icons in `public/icons`. The service worker
registers only in production builds. It caches hashed `/build/assets/*` and `/icons/*` plus the offline page, and
never HTML pages or Inertia responses, so a shared phone cannot show another user's page. Offline logging is not
supported.

## Supabase later

Supabase would be used as the Postgres database only (Laravel keeps auth): connect through the Supavisor session
pooler on port 5432. Supabase Storage (S3-compatible) can hold photos via Laravel's `s3` disk.

## Roadmap

M3 Vehicles (odometer, service schedules, next due) · M4 Nutrition (manual meals, daily totals) · M5 LLM layer and AI
logging · M6 Reminders (web push) · M7 Insights and chat.
