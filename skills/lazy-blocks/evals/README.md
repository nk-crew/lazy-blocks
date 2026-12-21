# Lazy Blocks skill evaluation

Run from the plugin checkout with Node dependencies, built plugin assets and
the Playwright Chromium browser installed. Start the repository's disposable
wp-env with Lazy Blocks active. Use the development URL printed by
`pnpm run env:ports`.

```sh
python3 skills/lazy-blocks/evals/run.py node_modules/.cache/lazy-blocks-evals/batch
node skills/lazy-blocks/evals/score.mjs node_modules/.cache/lazy-blocks-evals/batch http://localhost:8888
```

Replace the example URL with your worktree's development URL. To use the test
site, set `LZB_EVAL_SERVICE=tests-cli` and supply the matching test URL. The
scorer activates each generated theme in turn, then restores the original
theme and removes its temporary post and theme link. Stop wp-env afterward
with `pnpm run env:stop`.

Each case starts in a fresh theme with the same prompt and baseline files.
The treatment adds the skill and references to the project's `.agents/skills`.
The baseline has no project skill. `run.py` invokes headless `codex exec`
with `gpt-6.2-sol`. Use `--only with-faq`, for example, to repeat a single
variant in a fresh directory. Pass the same variant name as an additional
argument to the scorer to score just that variant.

For each completed session, the scorer requires the requested block in the
editor's inserter items and the requested sample instance in the editor. It
then checks the expected visible text on the published frontend. For the
field-group case it checks for both inputs in the post editor and saves the
sample values through WordPress REST before checking the frontend. The scorer
also records whether each implementation uses Lazy Blocks. The test checks
editor availability and rendering with the sample values. It does not measure
visual quality, test image downloads or evaluate MCP-driven authoring.

## First-attempt results

Twenty completed sessions on wp-env with WordPress 7.1.5 and Lazy Blocks from
the source checkout. A pass requires both the editor and frontend checks.

| Scenario | With skill | Without skill | Used Lazy Blocks without skill |
| --- | --- | --- | --- |
| Testimonials | Pass | Pass | No |
| Pricing table | Pass | Pass | Yes |
| FAQ | Pass | Pass | Yes |
| Hero | Pass | Pass | No |
| Team grid | Pass | Pass | Yes |
| Call to action | Pass | Pass | No |
| Gallery slider | Pass | Pass | Yes |
| Notice | Pass | Pass | Yes |
| Stats | Pass | Pass | Yes |
| Book details | Pass | Fail | No |
| **Passed** | **10/10** | **9/10** | **6/10 used Lazy Blocks** |

All ten sessions with the skill used Lazy Blocks. The first run without it
produced a native meta box for Book Details. Its seeded values rendered on the
frontend, but the post editor did not show the requested inputs. Both FAQ
implementations passed when rescored after fixing the scorer's accordion
locator. The generated themes stayed the same for that rescore.

One additional Book Details session without the skill reproduced the missing
editor inputs while the frontend passed. The twenty matched first attempts exclude
that retry and a baseline Testimonials pilot used to check the harness.

For install discovery, `npx skills add "$PWD" --list` reported `Found 1 skill`
and listed `lazy-blocks`. The CLI searches the repository's `skills/` directory
and requires string values for `name` and `description`. See the [CLI discovery source](https://github.com/vercel-labs/skills/blob/main/src/skills/discovery.ts).
