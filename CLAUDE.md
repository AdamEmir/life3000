# Life3000

Laravel 13 + Inertia 3 (SSR) + Vue 3.5 TS + Tailwind 4 + shadcn-vue, PostgreSQL, Pest v4. English + Malay, installable PWA.

## Commands

- Node tools need: `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v26.13.1/bin:$PATH" OBJC_DISABLE_INITIALIZE_FORK_SAFETY=YES`
- `CI=true composer ci:check` - full gate (vp check + vp test, vue-tsc, phpstan, pest); must exit 0 before a branch is done
- `php artisan test --compact --filter=X` - focused tests
- `npx vp check --fix resources` / `npm run types:check` - frontend format/lint + types
- `vendor/bin/pint` - PHP format
- `php artisan wayfinder:generate --with-form` - after any route change
- `php artisan llm:smoke > file` - real-LLM check; mask hosts/IPs before showing output

## Layout

- Features live in `app/Modules/<Name>/` (routes.php, Http, Services, Data = DTOs, Enums)
- Feature docs in `docs/features/*.md`; specs/plans in `docs/superpowers/{specs,plans}/`
- Each feature updates the README features table and CHANGELOG [Unreleased]

## Conventions

- Every UI string goes in `lang/en.json` AND `lang/ms.json` (parity test); counts use `$tChoice`
- Confirms use SweetAlert2 via `resources/js/composables/useConfirm.ts`, never native confirm/alert
- Targets ≥44 px (`h-11`/`min-h-11`); full-strength `ring-ring` focus; `min-w-0` on flex children - no sideways scroll at 360 px
- Dates use `User::today()` and the user's time zone; CarbonImmutable is the default
- Password-gated pages put `RequirePassword` on the page GET too; a download reached from Inertia returns `Inertia::location()`
- Responses with personal data send `Cache-Control: no-store, private`

## Tests

- Time is frozen with `travelTo`: never compare `time()`/`date()` against it; use `confirmedSession()` (tests/Pest.php), called after `travelTo`
- `fakeVapid()` / `pushDevice()` make throwaway push keys; EC coordinates must be padded to 32 bytes
- Tests that download an export unlink the temp file
- Pest `toEqual` is loose (`null == 0.0`): assert nulls with `toBeNull()`/`toBe()`
- The `local` disk has `throw => false`: `Storage::put()`/`delete()` return false on failure, so check the result

## Rules

- Never read or print `.env` values (OLLAMA_*, VAPID keys); use key names only. Adam edits `.env` himself
- Commits: `<type>: <short description>`, no AI attribution
- Stage files by path; never `git add -A`/`.`: `docs/learning/` is Adam's private untracked notes
- After switching to a branch that adds migrations, run `php artisan migrate --no-interaction` on the dev DB
- One Playwright browser at a time, closed afterwards; subagents never drive the browser
- Merge, push and release only when Adam says so
