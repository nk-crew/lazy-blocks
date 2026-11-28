# AGENTS

Guidance for automated coding agents. **Do not mirror long-form docs here**—use [lazyblocks.com/docs](https://www.lazyblocks.com/docs/overview/) for product behavior and APIs.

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
- Run linters/tests relevant to your change (`npm run lint:*`, `composer`/PHPUnit/E2E per task)—see `package.json`.
- Do not commit secrets, production credentials, or destructive DB/env operations unless the user explicitly asks.

## Tests

- Lazy Blocks Pro's CI runs these E2E specs with Pro active (`CORE=true`, this repo as its `core-plugin` submodule). A test that asserts what free shows without Pro must skip itself when `process.env.CORE` is set.
- A locator must still find the same element when Pro adds controls, panels or options.

## Commands

Scripts are defined in `package.json` (e.g. `npm run build`, `npm run dev`, `npm run test:e2e`). Use those names; do not invent scripts.

## CI

`npm run ci:local` is the gate before a pull request. It runs the build, the
linters, PHPUnit, the PHP coding standards, and the E2E suite. Pull requests and
pushes to `master` run nothing on GitHub, so nothing else repeats these checks
before a merge.

A `v*` tag runs the same checks on GitHub, with the previous WordPress version and
WordPress trunk added, and deploys to WordPress.org only when they pass. A trunk
failure does not block the deploy. After any other failure the release is not
out: rerun a flaky failure with `gh run rerun <run-id> --failed`, and release a
real fix as a new version.

## WordPress.org changelog

Keep full release notes in `CHANGELOG.md`. Run `npm run changelog:trim` after adding
release notes to `readme.txt`. It keeps whole recent releases under the 3,000-word
target and preserves the archive link. The newest release can use the full
5,000-word WordPress.org limit, including the link. `npm run lint:readme` checks
the public section before publication. Keep patch release notes in the archive
linked from the readme before trimming them.
