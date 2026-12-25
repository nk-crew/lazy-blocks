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
| Post type, rights, hooks and registration of blocks | `classes/class-blocks.php` |
| Saving and reading block settings | `classes/class-block-storage.php` |
| List of blocks, their data and cache | `classes/class-block-registry.php` |
| Block output | `classes/class-block-render.php` |
| Blocks screen in admin: columns, actions, notices | `classes/class-block-admin.php` |
| Everything else in PHP | `classes/` |
| List of block settings | `LazyBlocks_Definition_Schema::SETTINGS`. Defaults, block data, `lazy-block.json`, its schema and JSON imports read it |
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
- PHPUnit and Playwright checks run on throwaway sites that `scripts/checks.mjs` makes from the stock `wordpress` and `mariadb` Docker images. They do not use wp-env. The first check on a machine downloads the images and WordPress; run `node scripts/checks.mjs download` to do that ahead.
- `WP_VERSION` (`latest`, `previous`, `trunk` or a release) and `PHP_VERSION` (such as `8.4`) choose what a check runs on.
- Playwright starts one site per worker. `E2E_WORKERS` sets their number. A spec that writes theme files uses `THEME_BLOCKS` from `tests/e2e/utils/config.js`, because every site has its own copy of the theme.
- Lazy Blocks Pro runs `scripts/checks.mjs` from its `core-plugin` submodule. Keep `E2E_SITES`, `E2E_THEME`, `E2E_WORKERS`, `WP_VERSION` and `PHP_VERSION` working for it.
- Run `pnpm run build:if-needed` before the first focused test and after changing asset sources. It returns at once when `build/` is current and rebuilds in about 20 s otherwise.
- pnpm passes `--` on to the script, so put arguments right after the script name.
- Run `pnpm run check:phpunit --filter RestPermissionTest` or
  `pnpm run check:playwright --project=chromium initial-loading.spec.js` while iterating.
  Add `--list` to a Playwright command to check its filter without starting WordPress.
- Run `pnpm run check:phpcs` for PHP coding standards, about 3 s. It uses compatible host PHP
  and locked Composer dependencies when available, with Docker as a fallback.
- Run `pnpm run check:phpstan` for PHP static analysis, about 15 s, or 2 s when cached. It needs host PHP.
  `phpstan-baseline.neon` holds the errors that were there when it was introduced: fix a new one
  instead of adding it, and delete an entry with the code it was about.
- `pnpm run lint` takes about 1 s, `pnpm run build:prod` 4 s with webpack's cache and about 7 s without it.
- `pnpm install --frozen-lockfile` takes 0.1 s when nothing changed and about 15 s for a fresh
  `node_modules` from pnpm's store.
- Run `pnpm run play` to open the actual Lazy Blocks checkout in WordPress Playground.
  Playground uses SQLite. Use the MariaDB checks for database behavior.
- Use `pnpm run env:start` only for manual testing.

## CI

`pnpm run ci:local` is the gate before a pull request. It takes 3 to 5 minutes on four cores. It runs the build, the linters, PHPStan and the
release archive checks together, then PHP coding standards and PHPUnit while the browser sites start,
then the complete Playwright suite. GitHub runs the focused Changelog check on pull requests that change the readme or its check.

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
