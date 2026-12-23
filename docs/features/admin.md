# Admin area

An owner-only area for running the app: how the AI is used and set up, who has an account, and whether the queue and
the scheduler are healthy. Module: `app/Modules/Admin`; pages: `resources/js/pages/admin/`. Related:
[AI logging](llm.md) · [Reminders](reminders.md) · [Insights](insights.md).

## Who is an admin

Admins are made and removed from the command line, never from the app:

```bash
php artisan admin:grant {email}    # make a user an admin
php artisan admin:revoke {email}   # remove admin; refuses the last admin
```

Everyone else gets a 404 on `/admin/*`, and the Admin link is not shown to them. Every write action (saving or
clearing a setting, disabling or enabling a user, retrying or deleting a failed job) asks for a recent password
confirmation first.

## Pages

- **AI usage** (`/admin/ai`). Calls over the last 24 hours, 7 days or 30 days: a count per task, failures, the median
  and 90th percentile time, "Over 60 s", the average reply tokens, a stacked chart per day (days are UTC days) and the last 50 calls.
- **AI settings** (`/admin/ai/settings`). See below.
- **Users** (`/admin/users`). Search by name or email; disable and enable accounts. You cannot disable yourself or
  another admin.
- **App health** (`/admin/health`). The queue, failed jobs (retry or delete one), push failures, and the scheduler's
  heartbeats: each scheduled command (`reminders:dispatch`, `insights:generate`, `model:prune`) shows when it last
  ran and is marked "Late" when it has not run for twice its interval, or has never run. The heartbeats live in the
  cache, so after `cache:clear` or `optimize:clear` the commands show "Late" until each has run again (up to 24 hours
  for `model:prune`). The failed jobs list shows the last 20.

Pages with write actions (AI settings, Users, App health) ask for the password on arrival, once per 3 hours, so a
first action never bounces to the confirm screen and gets lost. Disabled accounts get no push reminders and no weekly
insights.

## What is never shown

The pages show counts and times only: no prompts, no replies, no meal names, no photos and no user text. The AI
connection (base URL, username, password) is never editable and never shown; it stays in `.env`.

## AI settings

Settings are stored in the `app_settings` table and override the `.env` values: the on/off switch, the reasoning
effort, a model per task, a per-user call limit per task (per hour, or per 24 hours for the weekly insight), the AI timeout (10 to 150 s), the reply token limit and the
temperature.

- **Use .env value** removes one override, so the `.env` value applies again.
- Turning the AI on is refused when `.env` sets no AI driver.
- A limit of `0` blocks that task.
- Settings apply before each queued job, so a change reaches a running queue worker without a restart.

## Disabling a user

A disabled user is logged out, refused at login (password, two-factor and passkey) and blocked on every request.
Enabling the account lets them sign in again. Nothing is deleted.

## Pruning

The daily `model:prune` removes AI call logs (`llm_requests`) after 90 days and push failures after 30 days, besides
the AI drafts and the reminder log it already pruned.
