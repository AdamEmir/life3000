# Git workflow (development stage)

Life3000 is pre-release. Until v1.0 (public launch) the project uses a small **main + develop** model: every
change lands on `develop` first, and `main` only moves when a milestone is released.

```
main     ──●────────────────────────●──────────────●───  releases only, tagged v0.x.0
            \                      / (release)     \
develop      ●──●───●───●────●────●───●───●───●─────●──  integration, always green
                 \     /      \  /     \     /
feat/m3-…         ●──●         ●●       ●──●              short-lived work branches
```

## Branches

| Branch                                                              | Purpose                                                                 | Rules                                                                                                |
| ------------------------------------------------------------------- | ----------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| `main`                                                              | Released, deployable code. Each merge is a release with a tag.          | Never commit directly. Changed only by a release merge from `develop` or a hotfix. CI must be green. |
| `develop`                                                           | The integration branch for everyday development. New work starts here.  | Never commit directly. Changed only by merging a work branch. CI must be green.                      |
| `feat/<topic>`                                                      | A feature or milestone slice, e.g. `feat/m3-vehicles`, `feat/ui-motion` | Branch from `develop`, merge back into `develop`                                                     |
| `fix/<topic>`                                                       | A bug fix on unreleased work                                            | Branch from `develop`, merge back into `develop`                                                     |
| `chore/<topic>`, `docs/<topic>`, `refactor/<topic>`, `test/<topic>` | Tooling, docs, refactors and tests                                      | Branch from `develop`, merge back into `develop`                                                     |
| `hotfix/<topic>`                                                    | An urgent fix to what is on `main`                                      | Branch from `main`, merge into `main` (patch tag) **and** into `develop`                             |

Branch prefixes match the commit types, so a branch name says what kind of change it carries.

## Everyday flow

```bash
git switch develop && git pull
git switch -c feat/m3-vehicles

# …work, commit in small steps…
composer ci:check && npm run build      # the same checks CI runs

git switch develop && git pull
git merge --no-ff feat/m3-vehicles      # keeps the branch visible in history
git push origin develop
git branch -d feat/m3-vehicles
```

- Merge with `--no-ff`, so each feature appears in history as one unit and can be reverted with a single
  `git revert -m 1 <merge>`.
- Rebase a work branch on `develop` only while the branch is still private (not yet pushed). After that, merge
  `develop` into it instead.
- Keep work branches short: a milestone may take several branches (for example backend, UI and polish).
- Once GitHub is the review place, open a pull request into `develop` instead of merging locally. CI runs on every
  pull request.

## Releasing a milestone

When `develop` holds a finished milestone and CI is green:

```bash
git switch main && git pull
git merge --no-ff develop -m "release: v0.2.0 (M3 Vehicles)"
git tag -a v0.2.0 -F docs/releases/v0.2.0.md
git push origin main --follow-tags
```

Before tagging:

1. In [`CHANGELOG.md`](../CHANGELOG.md), move the `[Unreleased]` entries under the new version and update the
   compare links at the bottom.
2. Write the release notes for people who use the app in `docs/releases/vX.Y.Z.md`: highlights, what's new,
   privacy notes, known limitations, what's next, and a short section for developers. Copy the layout of
   [`v0.1.0.md`](releases/v0.1.0.md).
3. Commit both on `develop` (`docs: release notes for vX.Y.Z`), then merge into `main` as above.

The annotated tag carries the release notes (`git tag -a v0.2.0 -F docs/releases/v0.2.0.md`). On GitHub, publish
the same file as the release text under **Releases → Draft a new release**, or with
`gh release create v0.2.0 -F docs/releases/v0.2.0.md`.

## Versions

Versions follow [Semantic Versioning](https://semver.org) and stay below 1.0 until public launch:

| Version | Content                                                        |
| ------- | -------------------------------------------------------------- |
| v0.1.0  | M1–M2: foundation, EN/BM, PWA, body targets, weight, UI motion |
| v0.2.0  | M3 Vehicles                                                    |
| v0.3.0  | M4 Nutrition                                                   |
| v0.4.0  | M5 LLM layer                                                   |
| v0.5.0  | M6 Reminders                                                   |
| v0.6.0  | M7 Insights and chat                                           |
| v1.0.0  | Public launch                                                  |

A hotfix on a released version bumps the patch number, for example v0.2.1.

## Commits

- Format: `<type>: <short description>`, where type is `feat`, `fix`, `refactor`, `docs`, `chore` or `test`. Merge
  commits for releases use `release: vX.Y.Z (…)`.
- Each commit should leave the tests passing. Don't commit `.env*` files or secrets (`.gitignore` covers them).

## CI and branch protection

`.github/workflows/tests.yml` runs the full check suite on pushes to `main` and `develop` and on every pull request.
Branch protection is set on GitHub under **Settings → Branches**. For both `main` and `develop`:

- require the `tests / ci` check to pass;
- block force pushes and deletion.

Set `develop` as the repository's default branch during the development stage, so new pull requests target it.
