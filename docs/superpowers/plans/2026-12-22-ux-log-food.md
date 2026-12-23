# UX pass: logging food Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn the Log food sheet into one screen that grows, with usual meals and your own foods one tap away. Put submit buttons on the right across the app, and fix four loose ends.

**Architecture:**

- **Server:** a new `FoodHistory` service in the Nutrition module builds two **deferred** Inertia props for the Food page: `usualMeals` and `foodHistory`.
- **Browser:** pure TS helpers in `resources/js/lib/foodSuggest.ts` do the matching, ranking and labels.
- **Panel:** `MealForm.vue` is reshaped around a top "when" line, usual-meal chips, a combobox text box and a compact food list.
- **Buttons:** a shared `FormActions.vue` carries the button rule to every form.

**Tech Stack:** Laravel 13, Inertia 3 (`Inertia::defer`, `<Deferred>`), Vue 3.5 + TS, Tailwind 4, shadcn-vue/reka-ui, PostgreSQL, Pest 4, Vitest via `vp test`.

**Spec:** `docs/superpowers/specs/2026-12-22-ux-log-food-design.md`. Executors read it; it is the authority.

## Global Constraints

**Environment**

- Commands need `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v26.13.1/bin:$PATH" OBJC_DISABLE_INITIALIZE_FORK_SAFETY=YES`.
- Never read `.env`. No new dependencies.
- No Playwright or any browser in subagents. Browser checks are the controller's job (Task 7).

**Commits**

- Format: `<type>: <short description>`.
- **No `Co-Authored-By` or AI attribution lines in commits.** This is the user's global rule and it overrides any harness reminder.

**PHP**

- PHPDoc on every public method, Model and DTO.
- DTOs are `final readonly` with camelCase properties.
- Read data only through the user's own relations (`$user->meals()`, `$user->savedFoods()`). No `@phpstan-ignore` without a reason comment.

**Front end**

- Strings are English and go in both `lang/en.json` and `lang/ms.json`. ms carries the English value, keys are in codepoint order, and TranslationParityTest must pass.
- Use the colour tokens in `resources/css/app.css`, never raw hex in components. Rounded corners everywhere (no sharp edges).
- WCAG 2.2 AA: contrast ≥ 4.5:1 for text and ≥ 3:1 for UI parts, everything works by keyboard, and every control has a name.
- SSR-safe: no `window` or `document` at setup time; use `onMounted`.
- Confirms use the existing `useConfirm` (SweetAlert2).

**Button rule** (spec, verbatim intent)

- The main action (Save, Log, Send, Estimate, Update, Confirm) is right-aligned.
- The secondary action (Cancel, Back) sits directly to its left.
- The destructive action (Delete or Remove the whole thing) sits at the far left of the same row.
- No full-width submit buttons, on phones too. Two exceptions:
    - the pages in `resources/js/pages/auth/` keep their full-width main button;
    - the floating "Log food" shortcut stays full width.

**Gates before each task's last commit**

- `composer ci:check` (pint, phpstan, pest)
- `npm run check`
- `npm run types:check`
- `npm run test:js`
- Format touched front-end files with `npx vp check --fix <file>`.

## Review Focus

1. **Food names that differ only by case or spaces** ("Teh Tarik", "teh tarik ") must be one food in history and one group key for usual meals. Pinned in Task 1 (`it merges foods that differ only by case and spaces`) and Task 2 (`dedupes a history food that is also in My foods`).
2. **A description that ends in a separator** ("nasi lemak, ") gives no suggestions. A single word with no separator ("teh t") is itself the fragment. Pinned in Task 2 (`currentFragment` cases).
3. **The 30-day window is in the user's timezone.** A meal on the user's local day 30 days back is in; day 31 is out, even when UTC says otherwise. Pinned in Task 1 (`counts 30 days back from the user's own today`).
4. **Enter while an IME is composing** must not pick a suggestion or run Estimate. Pinned in Task 4 (a keydown guard on `event.isComposing`, checked in the Task 7 browser pass).
5. **A row's `origin` tag must never reach the server.** Unknown `foods.*.origin` keys must not be posted. Pinned in Task 2 (`toPostedFood strips origin`) and used by Task 5's submit.

---

### Task 1: Usual meals and food history on the Food page

**Files:**

- Create: `app/Modules/Nutrition/Services/FoodHistory.php`
- Create: `app/Modules/Nutrition/Data/PastFoodData.php`, `HistoryFoodData.php`, `UsualMealData.php`
- Modify: `app/Modules/Nutrition/Http/Controllers/FoodDayController.php` (props and docblock)
- Modify: `resources/js/types/nutrition.ts` (add the TS types)
- Test: `tests/Feature/Nutrition/FoodHistoryTest.php`

**Interfaces:**

- **Produces, PHP:**
    - `PastFoodData(string $name, float $quantity, ?string $unit, int $kcal, float $proteinG, float $carbsG, float $fatG)`, with `static fromItem(MealItem $item): self`.
    - `HistoryFoodData(PastFoodData $food, int $uses)`.
    - `UsualMealData(list<PastFoodData> $foods, int $kcal, int $times)`.
    - `FoodHistory::usualMeals(User $user): array<string, list<UsualMealData>>`. Keys are all four `MealType` values, always present, possibly empty lists.
    - `FoodHistory::foods(User $user): list<HistoryFoodData>`.
- **Produces, TS (`resources/js/types/nutrition.ts`):**
    - `PastFood = { name: string; quantity: number; unit: string | null; kcal: number; proteinG: number; carbsG: number; fatG: number }`
    - `HistoryFood = { food: PastFood; uses: number }`
    - `UsualMeal = { foods: PastFood[]; kcal: number; times: number }`
    - `UsualMeals = Record<MealType, UsualMeal[]>`
- **Produces, page props:**
    - `usualMeals` and `foodHistory`, both through `Inertia::defer(...)` in one group named `history`, so they load in one partial reload after the page paints.
    - Saving or deleting a meal redirects back to `food.index`, which reloads them, so no extra wiring is needed.

**Rules (from the spec, with the Claude calls in its last section):**

- **Window.** Usual meals count back 30 days from `$user->today()`: `eaten_on` from today minus 29 days to today, inclusive, by the user's local date. History has no date window.
- **Usual-meal grouping.**
    - Group key: the meal's distinct item names, `mb_strtolower(trim())`, sorted, joined by `"\n"`.
    - Group order: times desc, then the latest meal (`eaten_on` desc, then `id` desc).
    - Keep at most 4 per meal type.
    - Each group shows its **latest** meal's items, in item order. `kcal` is their sum and `times` is the group's count.
- **History.**
    - Distinct foods by `lower(trim(name))`, keeping the 200 most recently used. Recency is the latest `meals.eaten_on`, then `meal_items.id`.
    - The numbers come from that most recent item. `uses` is the count of items with that name across all of the user's meals.
    - Order of the returned list is recency desc. Ranking happens in the browser.
    - Do it in SQL (Postgres `DISTINCT ON` or a window function is fine). Never load every item into PHP.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/Nutrition/FoodHistoryTest.php`.
    - Use the existing `logMeal($user, 'Y-m-d', MealType, [[name, kcal, p, c, f], ...])` helper from FoodDayTest.
    - Use `travelTo('2026-12-22 04:00:00')`, which is 12:00 in Kuala Lumpur.
    - Assert through `assertInertia` with `->loadDeferredProps('history', fn (Assert $reload) => ...)`, and check the initial response is `->missing('usualMeals')->missing('foodHistory')`.
    - The tests:
        - `it('keeps both lists off the first response and loads them deferred')`
        - `it('groups usual meals by the same foods, most often first')`: lunch "Nasi lemak + Teh tarik" ×3 and "Roti canai" ×1 gives `usualMeals.lunch.0.times = 3`, `usualMeals.lunch.0.kcal` = the latest of the three meals' sum, and `usualMeals.lunch.1.foods.0.name = 'Roti canai'`.
        - `it('breaks a tie by the most recent meal')`
        - `it('keeps at most 4 usual meals per type and lists every type')`: 5 lunch groups give 4, and `usualMeals.dinner` is `[]`.
        - `it('counts 30 days back from the user's own today')`: a lunch on 2026-11-23 local is in, 2026-11-22 is out. The user's timezone is Asia/Kuala_Lumpur.
        - `it('merges foods that differ only by case and spaces')`: "Teh Tarik" and "teh tarik " give one history entry with `uses = 2` and one usual group.
        - `it('takes history numbers from the most recent use')`
        - `it('caps history at the 200 most recently used foods')`
        - `it('never shows another user's meals')`

- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Nutrition/FoodHistoryTest.php`.
      Expected: FAIL (the props are missing).

- [ ] **Step 3: Implement** the DTOs, `FoodHistory`, and the two deferred props in `FoodDayController::index`. Update the controller docblock's prop list, then add the TS types.

- [ ] **Step 4: Run** the same test file, then `composer ci:check`.
      Expected: all pass, PHPStan 0 errors.

- [ ] **Step 5: Commit** with `feat: usual meals and food history for the Food page`.

---

### Task 2: Suggestion and label helpers

**Files:**

- Create: `resources/js/lib/foodSuggest.ts`
- Modify: `resources/js/lib/nutrition.ts`, `resources/js/types/nutrition.ts`
- Test: `tests/js/lib/foodSuggest.test.ts`, `tests/js/lib/nutrition.test.ts`

**Interfaces:**

- **Consumes:** `PastFood`, `HistoryFood`, `UsualMeal` (Task 1), `SavedFood`, `FoodDraft`.
- **Produces, in `types/nutrition.ts`:**
    - `FoodDraft` gains `origin?: 'ai' | 'yours'`.
    - `Suggestion = { kind: 'saved'; food: SavedFood } | { kind: 'past'; food: PastFood }`.
- **Produces, in `lib/nutrition.ts`:**
    - `foodFromPast(food: PastFood): FoodDraft`: numbers as strings like `foodFromSaved`, `origin: 'yours'`, no AI fields.
    - `foodFromSaved(...)` now sets `origin: 'yours'`, and `foodFromEstimate(...)` sets `origin: 'ai'`.
    - `toPostedFood(food: FoodDraft): Omit<FoodDraft, 'origin'>`.
- **Produces, in `lib/foodSuggest.ts`:**
    - `currentFragment(text: string): string`: the text after the last separator, start-trimmed. Separators are `,`, `+`, a newline, and the words `and` / `dan` (case-insensitive, whole word, spaces around).
    - `withoutFragment(text: string): string`: the text with the fragment **and the separator before it** removed, end-trimmed.
        - "nasi lemak and teh t" gives "nasi lemak".
        - "teh t" gives "".
        - Ruling for the spec's "replaces that fragment with nothing": a dangling "and" would feed Estimate a broken sentence.
    - `suggestFoods(text: string, saved: SavedFood[], history: HistoryFood[], limit = 5): Suggestion[]`:
        - Empty `text` (after trim) gives My foods only, alphabetical, up to `limit`.
        - Otherwise, with `f = currentFragment(text)`: when `f` is shorter than 2 characters, return `[]`.
        - Otherwise, match when `name.toLowerCase().includes(f.toLowerCase())`. My foods come first (alphabetical), then history by `uses` desc, then name.
        - A history food whose `lower(trim(name))` equals a My food's is dropped.
    - `usualMealNames(meal: UsualMeal, max = 32): string`: names joined `" + "`. Longer than `max` is cut to `max - 1` characters plus `"…"`. The template appends ` · {formatKcal(kcal)} kcal`.
    - `whenLabel(date: string, today: string, locale: string): string`:
        - `'Today'` when the date equals today; `'Yesterday'` when it is the day before.
        - Otherwise `Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short' })`, formatting the Y-m-d at UTC noon so it never shifts.
        - It returns the English keys `Today` / `Yesterday`. The caller translates them with `trans`.

- [ ] **Step 1: Write the failing tests** in `tests/js/lib/foodSuggest.test.ts`, plus additions to `nutrition.test.ts`.
    - **`currentFragment`:** "teh t" → "teh t"; "nasi lemak and teh t" → "teh t"; "nasi lemak dan teh" → "teh"; "roti, teh" → "teh"; "nasi lemak, " → ""; "a\nteh" → "teh"; "sandwich" → "sandwich" (the "and" inside a word is not a separator).
    - **`withoutFragment`:** "nasi lemak and teh t" → "nasi lemak"; "roti + teh" → "roti"; "teh t" → "".
    - **`suggestFoods`:**
        - `it('lists My foods alphabetically when the box is empty')`
        - `it('needs two characters of the current fragment')`
        - `it('ranks My foods first, then history by uses')`
        - `it('dedupes a history food that is also in My foods')`
        - `it('stops at five')`
    - **`usualMealNames`:** a short pair is joined; a long list is cut to 32 characters ending in "…".
    - **`whenLabel`:** today, yesterday, and `'2026-12-01'` in `en-MY` → "1 Dec".
    - **`foodFromPast`:** numbers as strings and `origin` 'yours'. **`foodFromEstimate`** sets `origin` 'ai'.
    - **`toPostedFood`:** `it('toPostedFood strips origin')`.

- [ ] **Step 2: Run** `npm run test:js`.
      Expected: FAIL (the module is missing).

- [ ] **Step 3: Implement.**

- [ ] **Step 4: Run** `npm run test:js && npm run types:check`.
      Expected: pass.

- [ ] **Step 5: Commit** with `feat: food suggestion and label helpers`.

---

### Task 3: Buttons on the right, and the covered meal rows

**Files:**

- Create: `resources/js/components/FormActions.vue`
- Modify: `resources/js/components/motion/ThumbZoneAction.vue`
- Modify, the sweep: every form and dialog footer outside `pages/auth/` and outside `MealForm.vue` (Task 5 owns MealForm). Start from this list, then `grep -rln "<form\|DialogFooter\|SheetFooter" resources/js` for anything missed:
    - `components/`: DeleteUser, ManageTwoFactor, PasskeyRegister, TwoFactorRecoveryCodes, TwoFactorSetupModal, insights/ChatComposer, nutrition/SavedFoodsSheet, reminders/ReminderChoices, vehicles/OdometerForm, vehicles/ScheduleManager, vehicles/ServiceRecordForm, vehicles/VehicleForm, weight/WeightEntryForm
    - `pages/settings/`: all pages
    - `pages/vehicles/`: Show

**Interfaces:**

- **Produces:** `FormActions.vue`.
    - It has a default slot for the secondary and main buttons, written in DOM order (Cancel first, then Save) and right-aligned.
    - It has an optional `#destructive` slot that sits at the far left.
    - Its root is a `div` with `flex flex-wrap items-center gap-2`. The destructive wrapper has `mr-auto`; the default wrapper has `ml-auto flex gap-2`.
    - It takes no props except `class`.

**Steps**

- [ ] **Step 1: Fix ThumbZoneAction's spacer.**
    - The spacer height must equal the fixed button's offset plus its height: `calc(var(--bottom-nav-height,3.5rem) + 0.75rem + 3rem + 0.75rem)`.
    - That covers the bottom-nav offset, the `h-12` button and a gap, so the last row of Today, Food, Weight and Vehicles is no longer hidden behind it.
    - Keep `md:hidden`.

- [ ] **Step 2: Add `FormActions.vue`** with a PHPDoc-style comment on its purpose and slots.

- [ ] **Step 3: Sweep.**
    - Wrap each footer in `FormActions`.
    - Remove `w-full` / `w-full sm:w-auto` from submit buttons, including the `SaveButton` callers in WeightEntryForm, VehicleForm and ServiceRecordForm.
    - Put any whole-thing Delete or Remove into `#destructive`.
    - A row-level remove (one food, one schedule line) stays where it is.
    - ChatComposer's Send stays beside its textarea, right-aligned. Dialog footers (TwoFactorSetupModal "Continue") become right-aligned and not full width.
    - Do not touch `pages/auth/*`, the floating "Log food" / ThumbZoneAction buttons, or the SweetAlert2 order.

- [ ] **Step 4: Check the existing feature tests that look for these buttons.**
    - Run `composer ci:check && npm run check && npm run types:check`.
    - Expected: all pass. Nothing behavioural changed, so no new test is needed.
    - The controller checks the layout in the browser in Task 7.

- [ ] **Step 5: Commit** with `refactor: put form actions on the right`.

---

### Task 4: The start of the Log food panel: when-line, usual-meal chips, suggestion box

**Files:**

- Create: `resources/js/components/nutrition/MealWhenLine.vue`, `UsualMealChips.vue`, `FoodTextBox.vue`
- Modify: `resources/js/components/nutrition/AiMealPanel.vue`, `MealForm.vue` (the top half only), `resources/js/pages/nutrition/Index.vue`
- Modify: `lang/en.json`, `lang/ms.json`

**Interfaces:**

- **Consumes:**
    - Task 1's `usualMeals` / `foodHistory` props, which are `undefined` until loaded.
    - Task 2's `suggestFoods`, `currentFragment`, `withoutFragment`, `usualMealNames`, `whenLabel`, `foodFromPast` and `foodFromSaved(food, 1)`.
- **Produces:**
    - `MealForm` gains the props `usualMeals?: UsualMeals` and `foodHistory?: HistoryFood[]`, and keeps `savedFoods`.
    - `Index.vue` declares both as optional props and passes them through.
    - The text box id becomes `meal-text`. `Index.vue`'s `mealFocus` for a new meal is `'meal-text'` in all cases, AI or not.
    - Task 5 relies on a `MealForm` function `addFoods(drafts: FoodDraft[])`. It appends rows, and first drops rows that are completely blank (the starting blank row).

**Behaviour** (spec "The Log food panel (B)" and the Claude calls 2, 3, 5 and 6):

`MealWhenLine` (new meals and edits):

- **Collapsed:** one line showing `{Breakfast|Lunch|Dinner|Snack} · {whenLabel}` with a **Change** button (`aria-expanded`, `aria-controls`).
- **Open:** reveals the existing date input (`id="meal-date"`) and the four meal radios, moved from `MealForm` unchanged.
- **Closing:** it collapses after a meal radio is picked. It starts open when `form.errors.eaten_on` or `meal_type` is set.

`UsualMealChips` (new meals only, and only when chips exist for the current `form.meal_type`):

- **Heading:** "Eat these again".
- **Chips:** up to 4 buttons, each reading `usualMealNames(meal) + ' · ' + kcal + ' kcal'`.
- **Tap:** `addFoods(meal.foods.map(foodFromPast))`. This appends and never touches the AI draft or the portion base.
- **Loading:** while `usualMeals` is `undefined`, show one `Skeleton` line of chip height with `aria-hidden`.

`FoodTextBox` (new meals only):

- **The box:**
    - A multi-line textarea, `id="meal-text"`, `maxlength="1000"`, labelled "What did you eat?".
    - It has `role="combobox"`, `aria-autocomplete="list"`, `aria-expanded`, `aria-controls="meal-text-suggestions"` and `aria-activedescendant`.
- **The suggestion list:**
    - `ul#meal-text-suggestions[role=listbox]`, each option showing `name · kcal kcal`.
    - It opens on focus when the box is empty (My foods) and while typing.
    - It closes on Esc, on blur, and after a pick.
- **Keys:**
    - ArrowDown / ArrowUp move through the list.
    - Enter on a highlighted option picks it.
    - Enter with none highlighted, on a fine pointer (`matchMedia('(pointer: fine)')` read in `onMounted`), runs Estimate when it is enabled. Shift+Enter, and Enter on touch, add a new line.
    - **Ignore Enter while `event.isComposing`.**
- **Pick:** `addFoods([s.kind === 'saved' ? foodFromSaved(s.food, 1) : foodFromPast(s.food)])`, then set the text to `withoutFragment(text)`. Focus stays in the box.
- **Buttons, right-aligned under the box:** **Photo** (the existing PhotoButton, `id="meal-ai-photo"`) and **Estimate**. Both show only when `aiAvailable`. Estimate is disabled while the text is blank.
- **AI logic:** the estimate, photo, polling, limit and error logic stays in `AiMealPanel`. Refactor it to take the description through `v-model:text` and to render its buttons, without changing what it emits (`estimated`).
- **Without AI:** with no AI provider the box still suggests, and the hint line says to pick a food or use "+ Add a food".

- [ ] **Step 1: Build `MealWhenLine` and move the date and meal fields into it.** Run `npm run types:check && npm run test:js`.
      Expected: pass.

- [ ] **Step 2: Build `UsualMealChips` and `addFoods`, and wire the deferred props through `Index.vue`.**
    - The two props are optional; the chips skeleton shows while they are `undefined`.
    - Do not pass them in `useReloadOnResume`'s `only`, if it has one.

- [ ] **Step 3: Build `FoodTextBox` around the refactored `AiMealPanel`.**
    - Remove the old "My foods" chip row and its filter from `MealForm`. Saved foods now come through the empty-box suggestions.
    - Add the new strings to both lang files.

- [ ] **Step 4: Run the gates.**
    - `npm run check && npm run types:check && npm run test:js && composer ci:check`. TranslationParityTest is inside ci:check.
    - The existing nutrition feature tests must still pass unchanged.
    - Expected: all pass.

- [ ] **Step 5: Commit** with `feat: log food starts small with usual meals and suggestions`.

---

### Task 5: The food list and footer of the Log food panel

**Files:**

- Modify: `resources/js/components/nutrition/FoodRow.vue`, `MealForm.vue` (the lower half)
- Modify: `lang/en.json`, `lang/ms.json`
- Modify: `docs/features/nutrition.md`

**Interfaces:**

- **Consumes:** `FoodDraft.origin` and `toPostedFood` (Task 2), `FormActions` (Task 3), `addFoods` (Task 4).
- **Produces:** nothing for later tasks.

**Behaviour** (spec "Grown state", "Editing a saved meal", and Claude call 4):

**When the list shows**

- **New meal:** the Foods fieldset, the portion choice, Fix with AI and the links show only once at least one row has a name or kcal (the "grown" state). A chip, a suggestion, an estimate or "+ Add a food" grows it.
- **Edit:** always grown.
- **Start:** a new meal starts with no rows at all (`rows = []`), and `addFoods` appends. "+ Add a food" appends `blankFood()` and focuses its name.

**FoodRow**

- **Layout:** one compact line with name and kcal inputs (still editable inline), a tag and a `⋯` button (a `DropdownMenu`, labelled "More for {name}").
- **The ⋯ menu:** Details (toggles the existing details section), Save to My foods (the existing action) and Remove.
- **Tag:**
    - `origin === 'ai'` shows "AI"; `'yours'` shows "yours"; no origin shows no tag.
    - On an edit, rows built from saved items get `'ai'` when `aiConfidence !== null`; otherwise there is no tag. **Ruling:** a saved meal does not record where a row came from.
    - Editing an AI row keeps the "AI" tag and drops its reasoning, as the row already does.
- **Kept as they are:** the low-confidence marker, field errors, and "Details opens itself on an error in a hidden field".

**Under the list**

- **Links:** `+ Add a food` and `+ Add a note`. The note field shows when the meal already has notes.
- **Kept as they are:** the portion ×½/×2 and Fix with AI.

**Footer**

- **Layout:** `FormActions`, with **Delete meal** (edit only, the existing SweetAlert confirm) in `#destructive`, then **Cancel** (emits a new `cancel`, which `Index.vue` handles by closing the sheet), then a `SaveButton` labelled `Save :kcal kcal` with the live total.
- **The total line:** the old separate "Total" line goes; the total now lives in the Save label. Keep `data-meal-total` on the number span inside it.

**Submit**

- Post `rows.map(r => toPostedFood(r.food))`.
- Everything else is unchanged: the draft id, the client key and the error mapping.

**Docs**

- Update `docs/features/nutrition.md`:
    - the new flow;
    - the usual meals and history rules;
    - the keyboard behaviour.

**Steps**

- [ ] **Step 1: Add a feature test** in `tests/Feature/Nutrition/MealTest.php`: `it('ignores an origin key on posted foods')`. Post a meal whose foods carry `origin: 'yours'`, then assert it saves and has no `origin` column. Run it; it should already pass, which pins that the server never stores the key.
- [ ] **Step 2: Reshape FoodRow**, including the tag and the ⋯ menu.
- [ ] **Step 3: Reshape the lower half of MealForm:** the grown state, the links and the footer, wiring `cancel` in `Index.vue`.
- [ ] **Step 4: Update the strings and the docs.** Run `npm run check && npm run types:check && npm run test:js && composer ci:check`.
      Expected: all pass.
- [ ] **Step 5: Commit** with `feat: compact food list with Save on the right`.

---

### Task 6: The sidebar warning and the focus outlines

**Files:**

- Modify: `resources/js/components/ui/sidebar/SidebarProvider.vue`
- Modify: every `resources/js/components/ui/**` file that uses `focus-visible:ring-ring/50` or `focus-visible:ring-[3px]`
- Modify, if needed: `resources/css/app.css` (`--ring`)
- Test: `tests/js/lib/focusRing.test.ts`

**Steps**

- [ ] **Step 1: Write the failing test** `tests/js/lib/focusRing.test.ts`.
    - Read `resources/css/app.css` with `node:fs`.
    - Pull `--ring`, `--background`, `--card`, `--popover`, `--muted` and `--sidebar` from the `:root` and `.dark` blocks. Hex values only; convert any oklch value to hex in the CSS first.
    - Assert the WCAG contrast of `--ring` against each surface is **≥ 3:1**: `it('keeps the focus ring at 3:1 on every light surface')`, and the same for dark.
    - Also assert that no file under `resources/js/components/ui` contains `ring-ring/50`: `it('uses the full-strength ring in ui components')`.
- [ ] **Step 2: Run** `npm run test:js`.
      Expected: FAIL. `ring-ring/50` is present, and `--ring` may fail on some surface.
- [ ] **Step 3: Fix the ring.**
    - Replace the faint ring in the ui components with `focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background`.
    - Keep the `aria-invalid` destructive rings.
    - Adjust `--ring` in light and/or dark only if the test says so, staying in the palette family: #27425D / #0E1B48 / #87A7D0.
- [ ] **Step 4: Fix the hydration warning.**
    - In `SidebarProvider.vue`, `isMobile` must be `false` on the server and on the first client render. It should only follow `useMediaQuery` after `onMounted`: `const mounted = ref(false)`, and `isMobile = computed(() => mounted.value && query.value)`.
    - The desktop sidebar is hidden below `md` with CSS, so phones see no flash.
    - Then check any reka `useId` mismatch in the sidebar components. If ids come from reka components rendered only on one side, the fix above removes them.
    - The controller confirms the warning is gone in the browser in Task 7.
- [ ] **Step 5: Run the gates.** `npm run test:js && npm run check && npm run types:check && npm run build`.
      Expected: all pass.
- [ ] **Step 6: Commit** with `fix: clear focus outlines and sidebar hydration mismatch`.

---

### Task 7 (controller, browser): Check it in the browser and retake the welcome screenshots

The controller does this task, with one Playwright session that is closed afterwards. No subagent.

**The Log food flow at phone width (390×844) and desktop**

- The **usual-meal chip path** takes two taps: a chip, then Save.
- **Type-ahead:** "nasi lemak and teh t" suggests Teh tarik, and the pick leaves "nasi lemak".
- **IME guard:** a composing Enter does nothing.
- **Estimate** appends its foods.
- **The ⋯ menu** works by keyboard.
- **Edit** shows Delete at the far left and has no chips or text box.
- **Cancel** closes the sheet.

**The rest of the app**

- **Forms:** every swept form has its buttons right-aligned; the auth pages stay full width.
- **The floating button:** the last meal row is visible above it.
- **Console:** no hydration warnings on Today, Food, Weight, Car and Insights.
- **Focus outlines:** visible in light and dark.

**Welcome screenshots**

- Retake `resources/images/landing/{today,targets,weight,car}.png` at the same pixel sizes as the current files, with the new palette, using the `m6-check@example.test` sample account.

**Finish**

- Close the browser.
- Commit with `docs: retake welcome screenshots with the new palette`.
