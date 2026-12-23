# AI logging (LLM)

Describe or photograph a meal, or photograph a workshop receipt, and an AI fills the form for you to check. Module:
`app/Modules/Llm` (the provider, drafts, photos); the tasks' own pages are Food (`Nutrition`) and Car (`Vehicles`).
Pages and components: `resources/js/components/llm/`, `components/nutrition/AiMealPanel.vue`,
`components/vehicles/AiReceiptPanel.vue`; the state machine is `composables/useLlmDraft.ts`.

## What users can do

- **Food, "Log food":** describe the meal ("2 roti canai and teh tarik") and press Estimate, or add a photo. A photo is
  attached first (a thumbnail with Remove); whatever is typed in the box goes with it as a note ("half the rice",
  "2 pieces of chicken"), stored as the draft's `input_text` and added to the request, then Estimate starts it. The foods
  appear below as editable rows with a banner ("AI estimate: check the amounts, then save."). A food the model was
  unsure about (confidence below 0.6) shows "Check this". The meal keeps its photo, shown when the meal is edited.
- **Food, "Fix with AI":** once any row has something in it, a "Fix with AI" button asks "What should change?" (for
  example "no egg, half the rice"). The AI redoes the rows from the correction and the banner says "AI fix: …". A row
  with numbers but no name is sent without a name and the AI suggests one; a row with no name and no numbers is left
  out (a unit alone does not count). With every row blank (or no rows), the AI works from the correction alone. It works on a new
  meal and when editing a saved one.
- **Food, "Why these numbers":** each AI-estimated food can open short notes: the portion ("2 pieces, about 200 g")
  and one line each for kcal, protein, carbs, fat, total sugar, added sugar, fibre and sodium. Editing a row's name or
  numbers removes its notes.
- **Food, other nutrients and grams:** the estimate also fills total sugar, added sugar and fibre (g) and sodium (mg),
  stored on `meal_items` (`sugar_g`, `added_sugar_g`, `fibre_g`, `sodium_mg`). Null means not known (typed by hand,
  or the model could not tell) and shows as "—"; it is never read as 0. The model's estimate of the weight eaten
  (`grams`) is kept in the notes and shown read-only beside the amount ("1 plate · about 450 g"), scaled with the
  portion; the user never types it. Day totals, My foods and the history do not carry these yet.
- **Car, "Scan receipt":** add a photo or PDF of a workshop receipt. The "Log service" sheet opens with the date, km,
  workshop, total, the matching services (each with its cost) and notes filled in, under the banner "Read from your
  receipt: check it, then save." Lines that match no catalogue service go into the notes ("Also on the receipt: …").
  A record saved this way shows "View receipt" in the history.
- Both are hidden when no provider is configured. Nothing is saved until the user presses Save.
- **Files:** both take any common photo format (HEIC included) or a PDF (first 3 pages); `PhotoButton` turns every
  file into one JPEG in the browser (`lib/prepareUpload.ts`), so the server still accepts only JPEG, PNG and WEBP up to 5 MB.

## The draft flow

1. **Start.** The page posts the text or photo (`useHttp`, multipart for a photo) to a start endpoint
   (`food.estimates.text`, `food.estimates.photo`, `food.estimates.refine`, `vehicles.receipts.store`). It validates, counts against the
   rate limit, stores the photo, creates an `llm_drafts` row (`pending`) and queues `RunLlmDraft`. The answer is
   **202** with the draft. A fix (`refine`) sends the rows and the correction as text only, never a photo; invalid UTF-8
   in a row name is replaced, never sent as an empty list.
2. **Queued job.** `RunLlmDraft` (`$tries = 1`, fixed `$timeout = 170` s) calls the
   task, validates and clamps the JSON into a DTO, and stores it as the draft's `result` (`ready`) or a failure code
   (`failed`).
3. **Poll.** The page asks `llm.drafts.show` every **2 s**, one request at a time. A draft still pending **210 s** after
   `started_at` is reported failed (`timeout`). The page's own backstop is **240 s**: it cancels the draft and shows
   "The estimate took too long. Try again."
4. **Review.** A ready draft fills the form; the banner takes the focus. The user edits and presses Save. (A new
   meal's estimate skips this: it is saved by itself in the background, see below.)
5. **Save.** The form posts `draft_id` with the usual fields. The save claims the draft **atomically inside its
   transaction** (see deviations): only the save that claims it keeps the photo and records the `source`
   (`text_ai`, `photo_ai`, `receipt_ai`). A draft that is not the user's, not ready, for another task or already pruned
   is a 422 on `draft_id`; the form then drops its draft id and the next Save sends the fields as typed. A draft that
   was already claimed still passes that check: the second save gets the AI source but not the photo.

Cancel (`DELETE llm.drafts.destroy`) and Try again (`POST llm.drafts.retry`, which counts against the limit) work on the
user's own drafts only; another user's draft is a 404. Drafts older than 24 h are removed by `model:prune` together
with an unsaved photo.

### Background meal estimates (saved by themselves)

A new meal's estimate does not wait in the sheet. When Estimate starts a text or photo estimate on an empty form, the
page posts `food.estimates.background` (`POST food/estimates/{draft}/background`, an Inertia visit that redirects back)
with the sheet's `meal_type`, `eaten_on` and `client_key`, and the sheet closes at once. Closing the sheet during an
estimate does the same. The food page then shows the estimate under its meal ("Analysing food…") and reloads
`estimates`, `meals` and `day` every 3 s while one is running.

- `BackgroundEstimates::keep` stores the target in the draft's `context.background`; `RunLlmDraft` fires
  `LlmDraftReady` when a draft turns ready, and the Nutrition module's `SaveBackgroundEstimate` listener saves it.
  Whichever comes second (keep or the job) saves the meal, through `MealWriter::create` with the sheet's client key
  and the draft id, so it is one meal however often it runs, and a photo estimate keeps its photo.
- The meal is saved as the AI gave it (source `text_ai` / `photo_ai`, confidence and reasoning kept); the user can open
  it to check or change it.
- A failed estimate stays under its meal ("This meal wasn't saved." with the reason) with Try again (`llm.drafts.retry`,
  still saved by itself) and Dismiss (`llm.drafts.destroy`). A running one past the stale limit shows as failed.
- When the form already has foods, Estimate keeps the old flow (the estimate fills the form for Save), so nothing typed
  is lost. Fix with AI and edits never run in the background.
- Refused: 404 without a provider, for another user's draft or for a fix; 422 on the meal, a day after today or a bad
  client key.

These are the only JSON endpoints in the app (start, poll, cancel, retry); every Save is an ordinary Inertia form post.

## Configuration

Keys are read from `.env` (names only here; an empty value counts as unset, so each is read with `env('X') ?: default`):

| Key                                                                                        | Purpose                                                                  |
| ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------ |
| `OLLAMA_BASE_URL`, `OLLAMA_USERNAME`, `OLLAMA_PASSWORD`                                    | The OpenAI-compatible server (the URL already ends in `/v1`); basic auth |
| `OLLAMA_MODEL`, `LLM_MODEL_MEAL_TEXT`, `LLM_MODEL_MEAL_PHOTO`, `LLM_MODEL_SERVICE_RECEIPT` | Model: the task's key, else `OLLAMA_MODEL`, else `Muse-Glimmer-1.5`      |
| `OLLAMA_TIMEOUT_MS`                                                                        | Request timeout (default 120000)                                         |
| `LLM_DRIVER`, `LLM_FAKE_DELAY_MS`                                                          | Force the fake driver; delay its answers (to see the waiting state)      |
| `LLM_MAX_TOKENS`                                                                           | Reply token limit (default 6000, never below 4000), see driver rules     |
| `LLM_REASONING_EFFORT`                                                                     | Thinking level: `low`, `medium`, `high`, `xhigh`; empty = model default  |
| `LLM_PHOTO_DISK`                                                                           | Disk for meal and receipt photos (default `local`)                       |
| `DB_TIMEZONE`                                                                              | Database session zone (default `UTC`), see deviations                    |

**Admin overrides.** Values saved on the admin AI settings page (`app_settings`, see [Admin area](admin.md)) override
the `LLM_*` keys and `OLLAMA_TIMEOUT_MS`; "Use .env value" removes an override. The connection keys are never
overridden. The AI timeout setting is capped at 150 s, and all three AI jobs (`RunLlmDraft`, `GenerateWeeklyInsightJob`,
`AnswerChatJob`) have a fixed 170 s job `$timeout`, above that cap.

**Driver rules:** `openai` when `OLLAMA_BASE_URL` is set, otherwise `fake`; but `fake` only when `APP_ENV` is `local` or
`testing`, so production without a provider has no driver (the AI is hidden and its endpoints 404). `LLM_DRIVER=fake`
forces the fake, again only in local/testing. The client sends `max_tokens` from `LLM_MAX_TOKENS` (default 6000, floor 4000; reasoning tokens count against it), temperature 0.2 and `response_format: {"type": "json_object"}`. A null, empty or blank
`content` is a failed call. The meal prompts ask for notes with each food, which makes answers longer: after changing a
model or the prompts run `php artisan llm:smoke --text="2 roti canai and teh tarik" --fix="only one roti" --photo=<file>`,
and if a reply comes back empty raise `LLM_MAX_TOKENS` to 8000. Exceptions carry only a failure code and an HTTP status; a request body (it holds the image)
is never logged.

## Ranges and clamping

The model's JSON is validated and clamped into DTOs before the user sees it.

- **Meals** (clamped): kcal integer 0–5,000 per food; protein, carbs and fat 0–1,000 g (1 dp); quantity 0.01–10,000
  (2 dp); 1–30 foods; name up to 120, unit up to 20; confidence 0–1 (2 dp); notes up to 200 characters per line and 120 for the
  portion, and a bad note becomes null (the food keeps its numbers).
- **Receipts** (out-of-range numbers become blank, because a clamped km would be wrong data): date 2000-01-01 up to the
  user's today; odometer 0–2,000,000 km; costs 0–100,000 MYR (2 dp); workshop up to 100; notes up to 1,000; 1–20 items,
  distinct service types. Items map to **catalogue types only** (by `service_types.key`).

## Rate limits

Per user and task, in a **fixed hourly window** (`RateLimiter`, key `llm:{task}:{userId}`): `meal_text` 30,
`meal_photo` 20, `service_receipt` 10. A start or a retry counts; a fix counts against `meal_text`. Over the limit the start answers 422 on the field
("You've reached the limit of AI estimates for now. Try again in N min.").

## Photos

The browser resizes a photo to at most 1024 px on the long side, JPEG quality 0.82, before upload (this also removes its
EXIF). The server accepts JPEG, PNG and WebP up to 5,120 KB. They are stored on `LLM_PHOTO_DISK` (default `local`; keep it a private disk; `local` is
`storage/app/private` in development; s3 or Supabase Storage is a config change) under
`users/{userId}/meals/{uuid}.{ext}` and `users/{userId}/receipts/{uuid}.{ext}`.

Photos are served only through owner-checked routes (`food.meals.photo`, `vehicles.records.receipt`) with
`Cache-Control: private, no-store` and `X-Content-Type-Options: nosniff`; another user's, or a missing, photo is a 404.
They are deleted with the meal, the record, the car (its records' receipts first), the account (the `users/{id}` folder)
and an unsaved draft. There is no separate "remove photo".

## Tables

- **`llm_requests`:** the append-only cost log: user, task, model, tokens in and out, milliseconds, status. It holds no
  user content and is kept.
- **`llm_drafts`:** the polled estimate: user, task, status (`pending`, `ready`, `failed`), input text, photo path,
  context, result, error code, `started_at`, `consumed_at` (set when a save claims it). It holds user content and is
  pruned after 24 hours. A `refine_meal` draft has no photo (its rows go as text), so it is pruned with nothing to delete.

## Deviations from the product design

1. **Queued, not synchronous.** The design says the calls are synchronous with a loading state. Measured latency is
   about 30 s against a 60 s server timeout, too close to a request cycle, so a queued job fills a draft and the page
   polls it, showing "Estimating…" with Cancel, and failure and timeout states with Try again.
2. **An `llm_drafts` table** beside `llm_requests`, so a permanent cost log is not mixed with short-lived personal data.
3. **Small JSON endpoints** (start, poll, cancel, retry): an exception to "no REST API". They are same-origin,
   session-authenticated and CSRF-protected through Inertia's `useHttp`.
4. **Provider settings are `OLLAMA_*` keys** with HTTP basic auth (vLLM), not `base_url` plus `api_key`. A bearer-key
   provider needs one more key later.
5. **JSON-object mode, not JSON-schema output:** the server supports `json_object`; the DTOs enforce the shape.
6. **Receipt services map to catalogue types only;** other lines go into the notes. Out-of-range receipt numbers become
   blank, not clamped. Meal numbers are clamped.
7. **No separate "remove photo":** a photo goes with its meal, record, car or account.
8. **English-first strings:** the new strings are in `lang/en.json` and, as English placeholders, in `lang/ms.json`; a
   translation pass replaces them.

Decisions made while building, which differ from the plan:

9. **A draft is claimed atomically inside the save transaction** (`UPDATE llm_drafts SET consumed_at … WHERE consumed_at
   IS NULL`). Only the save that claims it gets the photo (the claim decides the photo, not the source: a later save of the same
   draft is still saved with the AI source, without a photo); there is no post-commit "mark consumed", so two saves
   of one draft cannot share a photo.
10. **The database session runs in UTC** (`config/database.php`, pgsql `timezone`, env `DB_TIMEZONE`, default `UTC`)
    because the drafts use `timestamptz`.
11. **`phpunit.xml` forces every LLM and OLLAMA variable** (both `<env force="true">` and `<server>`), so a test can never
    reach a real server whatever `.env` holds.
12. **A missing photo file answers 404,** and a car's receipt photos are deleted before the car (the database cascade
    fires no model events).
13. **Rate limits are a fixed hourly window** (`RateLimiter`), not a rolling one.
14. **A fix is its own task, `refine_meal`,** using the meal text model and the `meal_text` limit; its draft has no photo.
15. **The portion multiplier is client-side only** (see [Nutrition](nutrition.md)): it scales the numbers on the form
    and no AI call is made.
16. **Unnamed rows go to the AI as `null` names** and the AI suggests a name; only fully blank rows are dropped (client
    and server).
17. **Meal notes are stored** per food (`meal_items.ai_reasoning`), so they show again when a saved meal is edited.

## Insights tasks (M7)

Two more tasks use the same caller and are logged in `llm_requests`; see [Insights](insights.md).

| Task             | Model key                                 | Limit                                               |
| ---------------- | ----------------------------------------- | --------------------------------------------------- |
| `weekly_insight` | `LLM_MODEL_INSIGHTS`, else `OLLAMA_MODEL` | 3 per user per 24 hours (`limit_windows`, 86,400 s) |
| `chat`           | `LLM_MODEL_CHAT`, else `OLLAMA_MODEL`     | 30 per user per hour                                |

- **`LlmLimiter`** counts a task's calls per user over its window (`limits`, and `limit_windows` for a task whose
  window is not one hour). A refused chat retry does not count.
- **Messages** gain an `assistant` role (`LlmMessage::assistant()`) for the chat history.
- **The fake** answers both tasks; an input is failed when the newest user message contains `[fail]`.
- **Smoke:** `llm:smoke --insight --user=<id>` writes a weekly insight and `llm:smoke --chat="…" --user=<id>` answers a
  question from that user's logs; nothing is stored but the `llm_requests` rows. Run by the developer only.

## Running it

The estimates run in the queue, so a worker must be running. In development `composer dev` already runs
`queue:listen --tries=1 --timeout=0`. In production:

```bash
php artisan queue:work --tries=1 --timeout=170
```

AI jobs have a fixed 170 s timeout (the AI timeout setting is capped at 150 s); keep `DB_QUEUE_RETRY_AFTER` (default 180) above 170.

The scheduler must also run in production (`php artisan schedule:run` every minute): its daily `model:prune` is what
deletes drafts, and so their typed text, results and unsaved photos, after 24 hours.

To try it without a provider, set `LLM_DRIVER=fake` (and `LLM_FAKE_DELAY_MS=4000` to see the waiting state) in a local
`.env`: it answers canned meals, fixes and receipts, and an input containing `[fail]` fails (a fix too).

`php artisan llm:smoke --text="2 roti canai" [--fix="only one roti"] [--photo=path] [--receipt=path] [--insight --user=<id>] [--chat="…" --user=<id>] [--effort=low|medium|high|xhigh|default]` runs each task once against the real
provider and prints the results. It is manual and never runs in CI.

## Tests

No test calls a real server. Client tests build `OpenAiCompatibleClient` by hand against `Http::fake()`; tests that
touch photos call `Storage::fake('local')`, and tests that need a pending draft call `Queue::fake()` (otherwise the
`sync` queue runs the job inside the request).

- Unit: `tests/Unit/Llm/` (driver rules, meal and receipt estimate clamping).
- Feature: `tests/Feature/Llm/` (config, client, caller, drafts and their endpoints, tasks, photo store, smoke command),
  plus the estimate, save and photo tests in `tests/Feature/Nutrition/` and `tests/Feature/Vehicles/`.

## Known limits

- The notes ("Why these numbers") are English only; the prompts stay English.
- Reasoning makes answers longer, so an estimate or fix can take a few seconds more (see `LLM_MAX_TOKENS`).
- **Meal prompts** share `MealPrompt::RULES`: Malaysian food, drinks and chain menus as context, the proper name of
  each food (brand for a chain item, spelling fixed, in the user's language), a set meal split into its parts, and
  reasoning lines that explain each number from the food with rough figures, never from an earlier estimate or a
  correction.
- **Bracket repair:** the model sometimes closes a long answer as `}}}` instead of `}}]}`. `LlmCaller` first reads the
  answer as is, then between the first `{` and last `}`, then with lists and objects closed in the right order. An
  answer cut off inside a string stays `invalid_json`.
- **Thinking level:** `LLM_REASONING_EFFORT` is sent as `reasoning_effort` on every call when set. The self-hosted
  model accepts `low`, `medium`, `high` and `xhigh` and answers 400 to anything else, `none` included, so thinking
  cannot be switched off; the app only ever sends one of those four. `llm:smoke --effort=…` overrides it for one run,
  to compare the levels. The AI timeout stays at 60 s on purpose (response-time limits): the level is the lever for
  speed.
- The estimate panel and the fix panel can both run at once; the later result wins the rows.
- Typing in a row while a fix runs is overwritten when the fix lands.
- An estimate takes about 30 s.
- A photo the browser cannot decode is refused there ("This photo can't be read. Try a JPEG or PNG photo.") and
  nothing is uploaded. A photo that is read is re-encoded as a JPEG, which drops its EXIF.
- The new strings are English in Bahasa Melayu until the translation pass.
- Receipt lines are matched to the catalogue only, not to the user's own service types.
