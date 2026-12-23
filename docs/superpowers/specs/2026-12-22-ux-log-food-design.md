# UX pass: logging food, button placement, loose ends — design

Date: 2026-12-22 · Status: approved by Adam in conversation (mockup choice "B — one screen that grows")

## Why

Adam: "we need to improve the ui/ux. especially the ux". Logging food is the part that annoys him. Three things were named:

- **Too many fields.** Date, meal and notes each take a full block even though date and meal are already filled in.
- **The order is unclear.** Everything shows at once, so it isn't obvious what comes next. In his words: "how i log my food sequence whats next".
- **Typing the same meals again.** There is no "recent" or "log again". My foods lives in a separate panel.

He also gave a rule for the whole app: "any button submit normal on the right."

Success means logging a usual meal takes two taps (a chip, then Save). Logging a new meal means typing, Estimate, then Save, with one obvious next button at each step.

## Goals

1. The Log food panel becomes **one screen that grows**: it starts small and the food list appears once there is something to show.
2. Usual meals are one tap away, and foods from your own history appear as you type, with no AI and no wait.
3. Submit buttons sit on the right everywhere.
4. Fix four loose ends:
    - the floating Log food button covers the last meal row;
    - the sidebar hydration warning;
    - faint focus outlines;
    - the welcome page's teal screenshots.

## Non-goals

- Changing the AI itself: its speed (40–47 s on Adam's server), its prompts or its models.
- New nutrition data, such as a food database or barcodes.
- Redesigning the Food page's day view beyond the floating-button overlap.
- The BM translation pass. Strings are English first, and ms.json mirrors English.

## Anti-goals (a failure even if it works)

- Anything that adds a step to logging a usual meal.
- Losing an existing ability:
    - per-food protein, carbs and fat;
    - portion ×½/×2;
    - Fix with AI;
    - AI reasoning;
    - meal photo;
    - Save to My foods;
    - notes;
    - edit and delete a meal;
    - changing the date or meal.
- Keyboard, screen-reader or contrast regressions. WCAG 2.2 AA holds.
- Server-side rendering breaking: no `window` or `document` at setup.

## Approaches considered

- **0 — keep today's panel and only trim it.** Rejected: the order stays unclear.
- **A — two steps** ("What did you eat?" → "Check and save"). Clear, but it adds a screen and a Back button, and a usual meal still needs a step change.
- **B — one screen that grows (chosen by Adam).** The same panel starts tiny: usual-meal chips, a text box, Photo and Estimate. After a chip, a suggestion or an estimate, the food list grows in underneath and the main button becomes "Save N kcal".

Where history suggestions come from (builder's call, recorded as mine): **the server sends a compact list of the user's own foods with the Food page** (a lazy prop), and the browser filters it as you type. The alternative was a search endpoint queried on each keystroke. It was rejected because it adds latency and server load for a list that is small per user.

## The Log food panel (B)

### Top line

`Lunch · Today   Change`. Tapping **Change** reveals the existing date input and the four-way meal choice in place; they collapse again after a choice.

- **Opened from "Log food":** the meal is `suggestedMealType`, which already exists.
- **Opened from a meal section's "+ Add":** that section's meal.
- **Date:** the day the Food page is showing.
- **Wording:** "Today" or "Yesterday" for those two days, otherwise the localised short date.

### Start state

1. **Usual-meal chips.** Up to 4, titled "Eat these again".
    - **Source:** meals of this meal type that the user logged in the last 30 days, grouped by the same set of food names (case-insensitive), most frequent first, with the most recent as a tie-break.
    - **Chip label:** the food names joined with " + ", cut to fit, then " · N kcal", using the most recent meal's numbers.
    - **Tap:** fills the food list with that meal's foods, including their numbers, at once.
    - **No chips:** the row is hidden when the user has none.
    - **Changing the meal type:** this changes which chips show.
2. **Text box: "What did you eat?"**
    - **Suggestions:** as the user types two or more characters, up to 5 matching foods appear under the box from the user's own history plus My foods.
        - Matching is a case-insensitive substring of the name.
        - My foods rank first, then the most frequently logged.
        - Each suggestion shows the name and kcal.
    - **Picking a suggestion:** a tap or Enter adds that food with its last-logged numbers (or its My foods numbers) and clears the box.
    - **Accessibility:** this is a listbox under a combobox. Arrow keys move through it, Enter picks and Esc closes, per WAI-ARIA combobox.
3. **Buttons, on the right:** **📷 Photo** (the existing PhotoButton, any image or PDF) and **Estimate** (the existing AI estimate of the box text).
    - Estimate is disabled while the box is empty. The existing AI-unavailable and limit messages are kept.
    - Without an AI provider, Photo and Estimate are hidden. The box then works only for history suggestions, and "+ Add a food" is the manual path.

### Grown state

This is shown once the food list has at least one row: from a chip, a suggestion, an estimate or "+ Add a food".

- **Food list:** one line per food, showing the name, the amount, kcal, a tag and a **⋯** menu.
    - **Tags:** "yours" means it came from history or My foods; "AI" means it was estimated.
    - **The ⋯ menu:** Details (the existing protein/carbs/fat/portion fields and the AI reasoning toggle), Save to My foods, and Remove.
    - **Editing:** name and kcal stay editable inline, as today, so a quick kcal fix needs no menu.
- **Existing AI features keep working:** portion ×½/×2 and **Fix with AI** (refine) stay as they are, placed under the list.
- **Links under the list:** `+ Add a food` (an empty manual row) and `+ Add a note` (shows the notes field; it is shown already open when the meal has a note).
- **The text box stays** above the list, so another estimate can add more foods. New estimates append rather than replace; this follows today's behaviour where it already appends.
- **Buttons, on the right:**
    - **Cancel**, which closes the panel;
    - **Save N kcal**, where N is the live total.

### Editing a saved meal

The same panel opens already grown. **Delete meal** sits on the far left of the button row, behind the existing SweetAlert confirm.

### Server

New lazy props on the Food page (`food.index`), each read through the user's own relations:

- `usualMeals`: per meal type, at most 4, as a DTO.
- `foodHistory`: at most 200 distinct foods (by lower-cased name), with the last-logged numbers and a use count, as a DTO.

Both stay off the response until the panel opens, through an Inertia partial reload or `Inertia::optional`. Nothing about saving a meal changes: it still posts the same `food.meals.store` / `update`.

## Buttons on the right (whole app)

This applies everywhere, on phones too:

- **Main action** (Save, Log, Send, Estimate, Update, Confirm): right-aligned.
- **Secondary action** (Cancel, Back): directly to its left.
- **Destructive action** (Delete or Remove the whole thing): far left of the same row.
- **Width:** no full-width submit buttons, with one exception Adam chose: the sign-in pages (Log in, Register, Forgot and Reset password, Confirm password, Two-factor, Verify email) keep a full-width main button on phones.

The rule is applied with one shared footer pattern, a small `FormActions` component or utility, used by every form and sheet:

- Weight log
- Food
- Vehicles and services
- Settings pages
- Auth pages
- Notifications
- Insights chat
- Dialogs

The SweetAlert2 confirm button order already follows the platform convention and stays as is.

The floating "Log food" button on Today and Food is a shortcut, not a form submit. It stays full width (Adam's choice), but it must not cover content: the page gets bottom padding equal to its height plus spacing.

## Loose ends

- **Hydration mismatch.** The sidebar renders the mobile sheet on the server and the desktop layout on the client (`useIsMobile` / `useSidebar`), and the reka ids differ.
    - Fix: render the same tree on both sides until mounted, for example by deferring the mobile/desktop decision to `onMounted`, or wrapping in `<ClientOnly>`.
    - Success: no hydration warnings on Today, Food, Weight, Car and Insights in the dev console.
- **Focus outlines.** `ring-ring/50` measures 1.8–2.7:1. Use a full-strength 2 px outline (`--ring` at ≥ 3:1 against every surface) with an offset, applied through the shared ui components.
- **Welcome screenshots.** Retake `resources/images/landing/*.png` with the new palette, using the same views and sizes, with the browser at phone width.

## Constraints

- **Stack:** Laravel 13 / Inertia 3 + SSR / Vue 3.5 / Tailwind 4 / shadcn-vue. Use the existing tokens, never hard-coded hex. Rounded corners per the palette rule: no sharp edges.
- **Language:** English-first strings in both lang files, in codepoint order.
- **PHP:** PHPDoc on public methods and DTOs; readonly camelCase DTOs; ownership through user relations.
- **Tests:**
    - Pest for the new props: usual-meal grouping and order, the 30-day window, per-type filtering, the history cap and ranking, and that another user's meals never leak.
    - Vitest (`vp test`) for the pure TS: suggestion matching and ranking, the chip label, and total kcal.
- **No new dependencies.**

## Calls made after the builder check (Claude's, for Adam to check)

1. **Editing a saved meal.** It opens grown, _without_ the usual-meal chips, Photo and Estimate. "What did you eat?" stays, suggestions only: typing or opening its list adds a My food or a history food as a row, as on a new meal, so an edit can still add one in a tap. Fix with AI is the only AI action while editing, and drafts and photos stay new-meal only.
2. **My foods stay one tap away.** A tap or click on the empty text box (or ArrowDown) opens the suggestion list with My foods (up to 5, alphabetical). The focus the sheet gives the box as it opens does not open it, and the list sits in the flow under the box, pushing Photo and Estimate down rather than covering them. Typing filters My foods plus history. The separate My foods chip row and filter inside the panel go away. The My foods panel on the Food page (manage, edit, remove) stays.
3. **A chip appends.** Tapping a chip adds its foods to the list, like suggestions and estimates do. It never replaces rows. Chip and suggestion rows carry numbers only, with no AI confidence or reasoning. They don't touch the AI draft, its review banner or the portion base.
4. **Tags come from where the row came from when it was added.**
    - **AI:** from Estimate or Photo.
    - **yours:** from a chip, a suggestion or My foods.
    - **No tag:** typed by hand.
    - **Editing an AI row:** keeps "AI" but drops its reasoning, as FoodRow does today.
5. **Loading.** `usualMeals` and `foodHistory` are **deferred props** (`Inertia::defer`). They load right after the Food page paints, not when the panel opens, so the panel is instant. While they load, the chip row shows a one-line skeleton. Both are reloaded after a meal is saved or deleted, so a just-logged meal can become a chip.
6. **The text box stays multi-line.**
    - **What suggestions match:** only the fragment being typed, meaning the text after the last comma, "+", " and ", " dan " or newline. So "nasi lemak and teh t" suggests Teh tarik.
    - **Picking:** replaces that fragment with nothing and adds the food row.
    - **Enter:** picks the highlighted suggestion. With none highlighted, on a computer it runs Estimate (when enabled) and Shift+Enter adds a new line. On touch screens Enter adds a new line, matching the chat.
7. **History limits.**
    - `foodHistory` holds the 200 most _recently_ used distinct foods. Their ranking in suggestions is by use count.
    - The 30-day usual-meal window counts back from the user's own `today()`, in their timezone, not from the day being shown.
8. **The floating "Log food" button covers content because of its spacer.** `ThumbZoneAction`'s spacer ignores the bottom-nav height. The fix goes in `ThumbZoneAction` itself, so every page that uses it (Today, Food, Weight, Vehicles) stops being covered. (Final review: the layout's content already pads by the bottom-nav height, so the spacer is only the button and its gaps.)

## Left to the builder

- Exact component split (for example `LogFoodTopLine`, `UsualMealChips`, `FoodSuggestions`, `FoodLine`).
- The chip label truncation rule.
- The `FormActions` API.
- How "Change" animates.
- Which ui components carry the focus outline.
