---
name: life3000-batch
description: How to run a Life3000 feature batch end to end with agents - from Adam's decisions through spec, plan, per-task build and review, simplify, final review, browser check and the merge question. Use this whenever Adam asks to build, start, continue or "use agents for" a batch or a set of features in the Life3000 app (food, weight/body, car, reminders, insights, settings, admin), even if he doesn't say "batch" - e.g. "start the reminders batch", "continue with agents", "build the food features".
---

# Running a Life3000 feature batch

Adam picks features in batches and wants them built by agents with you as the coordinator. You decide process questions yourself (record them as rulings); only product decisions, merges, pushes and anything touching secrets go to Adam. He likes to learn along the way, so tell him briefly what each stage does and why.

The superpowers skills do the heavy lifting: `superpowers:brainstorming` → `superpowers:writing-plans` → `superpowers:subagent-driven-development` (SDD) → `superpowers:finishing-a-development-branch`. This skill is the Life3000 layer on top: which models, which plugins, what to check, and what never to do.

## 1. Decisions first

Ask Adam the product questions with AskUserQuestion: 1-4 per call, recommended option first and marked "(Recommended)", each question self-contained (he may not see earlier text). Ask only what changes what gets built: placement, scope, privacy, defaults. Save the answers verbatim to `.superpowers/sdd/designs/decisions.md` and a one-line pointer in memory - plans written later read them from there.

## 2. Spec and plan by agents

- Opus agents write `<batch>-spec.md` and `<batch>-plan.md` into `.superpowers/sdd/designs/`. Independent batches can be drafted in parallel; they only write those files (read-only on code, no tests, no browser).
- Give each: the draft (if any), `decisions.md`, `references/ui-guide.md` (binding for UI; distilled from the UI/UX Pro Max plugin), the house-style examples in `docs/superpowers/specs/` and `docs/superpowers/plans/`, and the writing-plans SKILL.md for format.
- Plans must name real paths (verified), include Global Constraints (English first + Malay parity, WCAG 2.2 AA + the UI guide, PHPDoc + DTOs, `app/Modules/` layout, user scoping + `findOrFail` ownership, no AI attribution) and a Review Focus.
- Read each agent's "decisions Adam should know" and ask Adam about any that change the product (e.g. encryption, health bands).
- When the batch starts, copy the spec and plan into `docs/superpowers/{specs,plans}/` and commit them on the batch branch.

## 3. Build: SDD per task

- Branch per batch. If the previous batch isn't merged yet (merging waits for Adam), branch from it and record that as a ruling.
- Per task: `task-brief` → implementer (**sonnet**) → `review-package BASE HEAD` → reviewer (sonnet for small/mechanical diffs, **opus** for security, privacy, time zones or algorithms) → fix rounds by resuming the same implementer → scoped re-review.
- **Never run implementers in parallel**: they share the PostgreSQL test database and the working tree. Read-only agents (reviewers, spec writers) can run in parallel.
- Ask reviewers to judge whether each test would fail if the behaviour broke, especially when an implementer admits writing tests after the code.
- Adam uses the app on the same working tree while agents build. Any task that adds a migration also runs `php artisan migrate --no-interaction` on the dev database (never fresh/rollback/reset), or his pages crash with "relation does not exist" - tests use a separate database and won't catch it.
- Tell every implementer to stage files by explicit path, never `git add -A` / `git add .` / `commit -a`: `docs/learning/` holds Adam's private untracked notes. Check `git show --stat` after each agent commit.
- Keep everything in the ledger (`.superpowers/sdd/<plan>/progress.md`): dispatches, verdicts, `Ruling:` lines, `minor (deferred)` lines. After compaction trust the ledger and `git log`.

## 4. After the last task

1. **code-simplifier** (the `code-simplifier:code-simplifier` agent) over the batch's source files only, behaviour unchanged, full suite green.
2. **Final review, two in parallel:** an opus whole-branch reviewer using `requesting-code-review/code-reviewer.md` (give it the ledger to triage deferred minors), plus the `/code-review` skill on `develop...<branch>`. Merge their findings.
3. **One fix wave** with test-first fixes, then an opus re-review of that diff. Where the plan and the spec disagree, the spec wins.

## 5. Browser check - you only

Subagents never touch the browser. You run exactly one Playwright session:

- Check `public/hot` (Vite dev server) first; log in with the test account Adam set up for checks.
- 360×800 viewport: no sideways scroll (`scrollWidth === clientWidth`), targets ≥44 px, new screens render, the feature's main flow works end to end (including password-confirm and real downloads, not just links).
- Inspect response headers for anything with personal data (`Cache-Control: no-store, private`).
- Change test data only to see a state, and **put it back** afterwards. Then `browser_close`.
- A one-class visual fix you can make yourself; anything with behaviour goes back to an implementer with a failing test first.

Browser checks keep finding what tests and reviews miss: clipped layouts, wrong plurals, cacheable personal data. Don't skip this step.

## 6. Finish

1. `CI=true composer ci:check` must exit 0. If a test fails only sometimes, find the cause; don't just rerun.
2. Update the project `CLAUDE.md` with durable learnings (claude-md-management), after Adam approves the diff.
3. Collect every `Ruling:` and `minor (deferred)` line for Adam, then delete the plan's SDD workspace.
4. Ask Adam: merge into `develop` locally / push + PR / keep the branch. Never merge, push or release without his answer.

## Never

- Read or print `.env` values (OLLAMA_*, VAPID keys) - names only; Adam edits `.env` himself.
- Raise the 60 s AI limit or set `LLM_REASONING_EFFORT` - those are Adam's calls.
- Add `Co-Authored-By` or any AI attribution to commits (`<type>: <short description>`).
- Run more than one browser, or let a subagent drive one.
- AI changes are checked on the real LLM (`php artisan llm:smoke > file`, mask hosts/IPs before showing output).
