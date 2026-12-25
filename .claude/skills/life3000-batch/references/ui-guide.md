# Life3000 UI guide for new features (from the UI/UX Pro Max plugin, adapted)

Source: ui-ux-pro-max 2.15.0 searches (ux, chart, vue, shadcn domains) and its pro-rules checklist, filtered for this
app. The app's existing look wins: teal brand tokens, Instrument Sans, shadcn-vue components, light/dark. Never add
raw hex colours in components — use the CSS tokens (`--primary`, `--progress`, `--destructive-text`,
`--muted-foreground`, `--border`).

## Must have (CRITICAL / HIGH)

1. **Contrast.** Body text ≥ 4.5:1 in both themes; meaningful icons and control borders ≥ 3:1. Muted text uses
   `text-muted-foreground`, never lighter.
2. **Targets.** Every tappable thing ≥ 44×44 px (`h-11` / `min-h-11 min-w-11`); 8 px+ between targets. Expand the hit
   area when the icon is smaller.
3. **Never colour alone.** Status (late, expired, too fast, over target) always has text and/or an icon as well.
4. **Icons.** `@lucide/vue` only, one stroke weight, no emoji as icons. Icons beside visible text get
   `aria-hidden="true"`; icon-only buttons get an accessible name.
5. **No horizontal page scroll** at 360 px wide. Wide tables scroll inside their own container; the page column needs
   `min-w-0` in flex layouts.
6. **Reserve space** for things that load (skeletons with the final height) — no layout shift.
7. **Feedback on every action** within ~100 ms: pressed state, then success toast or inline result. Buttons are
   disabled only while the request is in flight (with a label like "Saving…"), never pre-disabled.
8. **Undo over "Are you sure?"** for small reversible actions (a water tap, removing one glass): apply at once and offer
   Undo in the toast. Keep a SweetAlert2 confirm (useConfirm) for destructive, hard-to-undo actions (delete a photo,
   delete a car), naming the item and using specific button labels ("Delete photo" / "Keep").
9. **Live updates announce meaning, not numbers.** A count that changes uses one `role="status" aria-atomic="true"`
   with a sentence ("3 unread notifications"), never a bare "3" in an aria-live region.
10. **Empty states guide.** Explain what goes here and offer the action ("No measurements yet. Add your waist to see
    progress the scale can't show.").

## Charts (Chart.js via vue-chartjs, follow resources/js/components/weight/WeightChart.vue)

- Trends over time → line chart (area fill ≤ 20% opacity). Under 4 data points → show a stat line instead of a chart.
- Goal/target → a dashed reference line labelled in text, not only coloured.
- Multiple series differ by line style (solid/dashed) and a direct label, not hue alone.
- Always a text alternative: a one-sentence summary as `aria-label` plus a visually hidden data table (`sr-only`) with
  `scope` headers.
- Single value vs. target on Today (water, kcal) → a progress bar/ring with the numbers written beside it
  ("1.25 / 2.5 L").

## Forms

- Visible labels (never placeholder-only), helper text under the field, error right under the field tied with
  `aria-describedby` + `aria-invalid`.
- Dates in the user's locale (`formatDate`), relative where it helps ("in 12 days", "3 days ago") with the full date
  available.
- Side content in a shadcn `Sheet`; centred decisions in a `Dialog`. Let shadcn manage focus.

## Motion

- Motion only to show what changed (a glass filling, a toast). Respect reduce-motion (the app already has helpers —
  see docs/features/ui-motion.md). No decorative entrance animations.

## Privacy-sensitive UI (progress photos, export)

- Sensitive images are blurred until tapped when the user turns that on; never shown in notifications or previews.
- Downloads use a plain `<a href>` styled as a button so the browser downloads; say what's in the file before the
  click.

## Pre-delivery checklist (reviewers check these)

- [ ] 44 px targets, visible focus ring, logical tab order
- [ ] Light and dark both readable; borders visible in both
- [ ] Status never by colour alone; icons labelled or hidden
- [ ] 360 px wide: no page-level horizontal scroll, nothing clipped
- [ ] Empty, loading, error and success states exist
- [ ] Charts have a summary + sr-only table
- [ ] Every string in en.json and ms.json
