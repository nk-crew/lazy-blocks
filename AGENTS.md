# AGENTS

Guidance for automated coding agents. **Do not mirror long-form docs here**—use [lazyblocks.com/docs](https://www.lazyblocks.com/docs) for product behavior and APIs.

## Product

WordPress plugin: visual block builder for Gutenberg; blocks stored as CPT; PHP render + editor UI in React.

## Stack

- PHP (8+), WordPress Coding Standards
- Editor UI: React, `@wordpress/scripts`, SCSS
- `build/` is generated—edit sources under `assets/`, `controls/`, `classes/`

## Where to work

| Area | Location |
|------|----------|
| Block registration, CPT | `classes/` |
| Control types | `controls/<type>/` |
| Editor / builder UI | `assets/` |
| Hooks reference | filter names in code / docs site |

## Rules

- Prefer minimal diffs; follow existing patterns and naming.
- WordPress: sanitize/escape, nonces, capability checks for privileged actions.
- Run linters/tests relevant to your change (`pnpm run lint:*`, `composer`/PHPUnit/E2E per task)—see `package.json`.
- Do not commit secrets, production credentials, or destructive DB/env operations unless the user explicitly asks.

## Tests

- Lazy Blocks Pro's CI runs these E2E specs with Pro active (`CORE=true`, this repo as its `core-plugin` submodule). A test that asserts what free shows without Pro must skip itself when `process.env.CORE` is set.
- A locator must still find the same element when Pro adds controls, panels or options.

## Commands

- Use Node.js 26, pnpm, PHP 8.3 or later, Composer, and Docker for local development.
- In a fresh worktree, run `pnpm --package=@nk-crew/plugin-toolkit dlx nk-worktree-setup` to install dependencies and start WordPress. Pass `--no-env` to install only. The toolkit selects pnpm from `pnpm-lock.yaml`.
- Orb setup installs pnpm and Composer dependencies, builds assets and installs Chromium Headless Shell. For headed tests only, run `pnpm exec playwright install chromium`.
- Times here are from an Amp orb with WordPress and the Docker images already cached. The first WordPress check in a new orb downloads them first, which took up to 12 minutes; it prints `Waiting for wp-env` every 30 s meanwhile, so it is not stuck.
- Run `pnpm run build:if-needed` before the first focused test and after changing asset sources. It returns at once when `build/` is current and rebuilds in about 20 s otherwise.
- pnpm passes `--` on to the script, so put arguments right after the script name.
- To check a Playwright filter without starting WordPress, add `--list` to the focused command.
- Run `pnpm run check:phpunit --filter RestPermissionTest` or
  `pnpm run check:playwright --project=chromium initial-loading.spec.js` while iterating.
  The whole PHPUnit suite takes about 2 minutes on a new site and 1¼ minutes on a reused one;
  one Playwright spec takes 40–50 s, most of it preparing the site.
- For the full browser suite alone, run `pnpm exec nk-check playwright --shards=2`. Each shard gets its own site because tests delete shared blocks. It takes about 4 minutes. Keep `ci:local` as the pre-PR gate.
- Run `pnpm run check:phpcs` for PHP coding standards, about 3 s. It uses compatible host PHP
  and locked Composer dependencies when available, with Docker as a fallback.
- `pnpm run lint` takes about 1 s, `pnpm run build:prod` 4 s with webpack's cache and about 30 s without it.
- `pnpm install --frozen-lockfile` takes 0.1 s when nothing changed and about 15 s for a fresh
  `node_modules` from pnpm's store.
- Run `pnpm run play` to open the actual Lazy Blocks checkout in WordPress Playground.
  Playground uses SQLite. Use the MariaDB checks for database behavior.
- Use `pnpm run env:start` only for manual testing. In Linux Amp orbs, focused PHPUnit and Playwright runs restore an isolated site per checkout. Prefix the command with `NK_CHECK_FRESH=1` to discard it and run once on a disposable site.

## CI

`pnpm run ci:local` is the gate before a pull request and takes about 4 minutes. It runs the build, the
linters, PHP coding standards, PHPUnit, and the complete Playwright suite.
PHPUnit runs on the first of two disposable sites. The toolkit restores its database before both Playwright shards start. GitHub runs
the focused Changelog check on pull requests that change the readme or its check.

A `v*` tag runs the same checks on GitHub, with the previous WordPress version and
WordPress trunk added, and deploys to WordPress.org only when they pass. A trunk
failure does not block the deploy. After any other failure the release is not
out: rerun a flaky failure with `gh run rerun <run-id> --failed`, and release a
real fix as a new version.

To change only the WordPress.org pictures in `.wordpress-org/` between releases, merge them to
`master` and run `gh workflow run wporg-assets.yml`. It also sends `readme.txt` from `master`,
so run it only while the readme describes the released version.

## WordPress.org changelog

Keep full release notes in `CHANGELOG.md`. Run `pnpm run changelog:trim` after adding
release notes to `readme.txt`. It keeps whole recent releases under the 4,950-word
target and preserves the archive link. The newest release can use the full
5,000-word WordPress.org limit, including the link. `pnpm run lint:readme` checks
the public section before publication. Keep patch release notes in the archive
linked from the readme before trimming them.
