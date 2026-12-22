# Nutrition

Log what you eat and see the day against your targets. Module: `app/Modules/Nutrition`; pages:
`resources/js/pages/nutrition/Index.vue` (the Food tab) and the "Food today" card on Today; components:
`resources/js/components/nutrition/`.

## What it does

- **Log a meal:** "Log food" opens a sheet with the meal type (suggested from the user's local time), the day, and one
  or more foods. Each food has a name, quantity, unit, kcal and optional protein, carbs and fat. kcal is read as people
  type it (`1,200`, `1.200`, `1 200` are 1200); a bad value is shown beside its own row. Each Save is one meal.
- **Portion:** under the foods, a "Portion" control (½×, 1×, 1½×, 2×) scales every filled row's quantity, kcal and
  macros at once (see "The portion multiplier"). Blank rows are skipped.
- **My foods:** foods you eat often. Save one from its row in the meal sheet, or add, edit and remove them in the
  "My foods" sheet. Chips in the meal sheet add a serving of a saved food as a new row, ready to adjust. Removing a
  saved food never changes meals already logged: a meal keeps its own copy.
- **The day:** meals grouped breakfast, lunch, dinner, snack (then in the order logged), each with its foods and
  totals. Edit a meal (type, day, notes, foods) or delete it after a confirmation. Previous and next day buttons walk
  from 2000-01-01 to today; the future is not reachable.
- **Against the targets:** a kcal ring (drawn up to 100 %) with "970 kcal left" or "300 kcal over" in text, and a bar
  per macro ("28.5 / 140 g"). Without a body profile the day shows what was eaten and a link to set up targets.
- **Today:** a "Food today" card shows the ring, today's meals as "Breakfast · Roti canai · 360 kcal" and a link to
  Food. The thumb-zone action on phones is "Log food" (it opens the meal sheet); "Log weight" stays on the Latest
  weight card and the desktop header.

## How the numbers are read

- A food's kcal and macros are the **totals for the quantity eaten**, not per unit: 2 teh tarik at 120 kcal each are
  stored as quantity 2, kcal 240. Blank macros are stored as 0.
- Saved foods hold the numbers for **one serving**, with an explicit serving size and unit. Adding `n` servings to a
  meal multiplies them: quantity = n x serving size, kcal rounded to a whole number, grams to 1 decimal.
- Units are metric: kcal as an integer, grams as `decimal(5,1)`, quantity as `decimal(8,2)`.
- Ranges: kcal 0-5,000 per food; each macro 0-1,000 g; quantity 0.01-10,000; 1-30 foods per meal; name up to 120
  characters; unit up to 20; notes up to 500; the day from 2000-01-01 to the user's today.

## The portion multiplier

A client-side control in the meal form (`lib/portion.ts`); nothing about it is sent to the server except the numbers.

- **Base snapshot.** The form keeps each row's numbers as the 1× base and works every factor out from it, never from an
  already scaled row, so 2× then ½× is exact. Choosing 1× restores the base exactly (including `1,200` as typed).
  Blank rows (no name and no numbers) are skipped, so an empty row's default quantity is never scaled.
- **Rebase on a hand edit.** Typing a number in a row makes its current values the new base and the control
  goes back to 1×; at 1½× with kcal 500, typing 450 shows 1× and 2× then gives 900.
- **Rounding.** kcal to a whole number, grams to 1 decimal, quantity to 2 decimals (at least 0.01). A blank or
  unreadable value stays as it is.
- **No clamping.** The result may leave the usual ranges; the server's rules judge it on Save.
- **Only the totals are saved,** not the factor: a meal saved at 1½× reopens at 1×. A row's AI notes record the scale
  ("Scaled ×1.5") and the scale is multiplied along with the numbers.

## The totals rule

`Services/DailyTotals` adds a day's foods and compares them with `DailyTargets::fromProfile()`:

```
eaten       = sum of every food on the day            (grams added as whole tenths: no float drift)
remaining   = target - eaten                          (negative when over)
kcalPercent = round(eaten kcal / target kcal x 100)   (not capped; the ring stops at 100 %, the text says "over")
```

Without a complete profile `targets`, `remaining` and `kcalPercent` are null. `Services/FoodDiary::forDay` reads one
day through the user's own `meals()` relation and is used by both the Food page and Today.

## Business rules

- **A day is a date, not a moment.** Meals carry `eaten_on`, compared with `$user->today()`; "today" is the user's own
  day, so a meal logged at 00:30 in Kuala Lumpur counts on that local day.
- **Duplicates are impossible.** The sheet makes a `client_key` when it opens; `MealWriter::create` finds an existing
  meal with the same key for the user instead of inserting another (`createOrFirst`), so a double-tapped or retried Save
  logs once.
- **Ownership.** Every query starts at `$request->user()->meals()` or `savedFoods()`; another user's meal or saved food
  is a 404, and another user's meals never count in your totals.
- **No AI numbers are saved without review.** A meal is `source = manual` unless it was saved from an AI estimate
  (`text_ai`, `photo_ai`); the estimate only fills the form, and Save is always the user's.

## Differences from the product design

1. **`meals.eaten_on` (`date`) replaces `eaten_at` (timestamp).** Totals are per day of the user's life; a UTC moment
   would need a time-zone conversion in every query and would move meals to another day when the user's zone changes
   (architecture 5.4). The meal type already says when in the day.
2. **`meals.client_key` (`uuid`, unique per user) is added.** The sheet makes one key when it opens; a double-tapped or
   retried Save finds the existing meal instead of creating a second one ("duplicates impossible", architecture 11).
3. **Several meals per meal type per day are allowed.** Each Save is one meal (one batch of foods), which is what M5
   needs (one source and one photo per meal). The day view groups them by type.
4. **`meal_items` kcal and macros are the totals for the quantity eaten**, not per unit. Blank macros are stored as 0.
5. **`saved_foods` carry an explicit serving** (`serving_quantity`, `serving_unit`) beside the per-serving kcal / P / C / F.
6. **Food rows are posted as `foods[]`, not `items[]`:** the global validation attribute `items` already reads
   "services" / "servis" (Vehicles).

## Data

| Table         | Notes                                                                                                                                            |
| ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `meals`       | `user_id` (cascade), `eaten_on`, `meal_type`, `source`, notes, `client_key` (unique per user), `photo_path` (M5)                                 |
| `meal_items`  | `meal_id` (cascade), name, quantity, unit, kcal, `protein_g`, `carbs_g`, `fat_g` (totals for the quantity), `ai_confidence`, `ai_reasoning` (M5) |
| `saved_foods` | `user_id` (cascade), name, `serving_quantity`, `serving_unit`, kcal, `protein_g`, `carbs_g`, `fat_g` (per serving)                               |

## Routes

| Method | Path                     | Name                 |
| ------ | ------------------------ | -------------------- |
| GET    | `/food`                  | `food.index`         |
| POST   | `/food/meals`            | `food.meals.store`   |
| PUT    | `/food/meals/{meal}`     | `food.meals.update`  |
| DELETE | `/food/meals/{meal}`     | `food.meals.destroy` |
| POST   | `/food/saved-foods`      | `food.saved.store`   |
| PUT    | `/food/saved-foods/{id}` | `food.saved.update`  |
| DELETE | `/food/saved-foods/{id}` | `food.saved.destroy` |

`/food?date=Y-m-d` opens another day (anything invalid shows today). `/food#add-food` opens a new meal sheet.

## Tests

- Unit: `tests/Unit/Nutrition/DailyTotalsTest.php` (sums, remaining, over target, percent, no targets),
  `MealTypeTest.php` (order and the time-of-day suggestion).
- Feature: `tests/Feature/Nutrition/` covers the data model, the day page, meals (create, retried key, edit, delete,
  validation) and saved foods, including "another user's ... 404"; `tests/Feature/DashboardTest.php` covers the Today
  card (today's totals, the user's own day, other users' meals).

## AI logging (M5)

The "Log food" sheet of a new meal starts with an AI panel (when a provider is configured): describe the meal and press
Estimate, or add a photo. A queued job fills a draft that the page polls (see [AI logging](llm.md)); the estimated
foods replace the blank rows, under the banner "AI estimate: check the amounts, then save.", with "Check this" on any
food below 0.6 confidence. The numbers are editable and nothing is saved before Save.

- **Save** posts `draft_id` beside the usual fields. `MealWriter::create` claims the draft inside its transaction; the
  meal gets `source = text_ai` or `photo_ai`, and for a photo estimate the draft's photo becomes `meals.photo_path`.
  Each food keeps its `ai_confidence`. An expired (pruned) or not-ready draft is a 422 on `draft_id` and the
  form falls back to the foods as typed. `draft_id` is refused when editing.
- **Photos:** `GET /food/meals/{meal}/photo` (`food.meals.photo`) serves the meal's photo to its owner only,
  private and never cached; the edit sheet shows it. It is deleted with the meal.
- **Photo formats:** "Add a photo" opens the phone's chooser (camera, photos or files) and takes any common photo
  (JPEG, PNG, WEBP, GIF, BMP, AVIF, HEIC/HEIF; TIFF where the browser reads it) or a PDF (its first 3 pages); the
  browser turns it into a JPEG (long side 1024 px, 2000 px for a PDF, under 5 MB) before upload (`lib/prepareUpload.ts`).
- **AI notes:** `meal_items.ai_reasoning` (nullable JSON) holds the notes behind a food: `portion` (up to 120
  characters), `kcal`, `protein`, `carbs` and `fat` (up to 200 each) and `scale` (a number 0.01-100). Any other key is
  refused. The form shows them under "Why these numbers" and drops them when the row's name or numbers are edited.
- **Fix with AI:** the rows and a typed correction go to `POST food.estimates.refine`; the fixed rows replace the
  form's rows under the banner "AI fix: …". On a new meal the fix's draft is the meal's draft only when the form has
  none: a photo estimate keeps its own draft, so the meal stays `photo_ai` and keeps its photo; a manual or text meal
  fixed this way saves as `text_ai` (a fix has no photo). When editing a saved meal no `draft_id` is sent (it is
  refused on edit), so the source and photo never change and the fixed rows are saved like typed ones: they keep their AI notes but no "Check this" (confidence is only kept with a draft or on an AI meal).
- **Routes:** `POST food.estimates.text`, `food.estimates.photo` and `food.estimates.refine` start an estimate or a fix
  (404 without a provider; 422 over the hourly limit, which a fix shares with text).

![Food page on a phone: the day's ring, meals and macro bars](../screenshots/food-mobile.png)

## Food log reminder (M6)

`MealLogNudge` (`app/Modules/Nutrition/Reminders`) is an optional daily push, off by default and set to 20:00, at a time
the user picks. It is sent only when no meal is logged for the user's local day, and tapping it opens Food. See
[Reminders](reminders.md).
