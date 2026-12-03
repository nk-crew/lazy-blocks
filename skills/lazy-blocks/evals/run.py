"""Generate one disposable theme per Codex session. Run from the plugin root."""

import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import shutil
import subprocess

HERE = Path(__file__).resolve().parent


def run_case(job):
    case, variant, root = job
    name = f"{variant}-{case['id']}"
    theme = root / name
    theme.mkdir()
    subprocess.run(["git", "init", "-q", str(theme)], check=True)
    (theme / "style.css").write_text(f"/*\nTheme Name: {name}\n*/\n")
    (theme / "index.php").write_text(
        "<?php get_header(); while ( have_posts() ) { the_post(); the_content(); } get_footer();\n"
    )
    if variant == "with":
        destination = theme / ".agents/skills/lazy-blocks"
        destination.mkdir(parents=True)
        shutil.copyfile(HERE.parent / "SKILL.md", destination / "SKILL.md")
        shutil.copytree(HERE.parent / "references", destination / "references")

    prompt = (HERE / "theme-prompt.txt").read_text() + "\n" + case["prompt"]
    if "meta" not in case:
        prompt += f" Use block name lzb-eval/{case['id']}."
    with (root / f"{name}.jsonl").open("w") as events:
        result = subprocess.run(
            [
                "codex", "exec", "--ephemeral", "--ignore-user-config",
                "--sandbox", "workspace-write", "--model", "gpt-6.2-sol",
                "-C", str(theme), "--json", "-",
            ],
            input=prompt, text=True, stdout=events, stderr=subprocess.STDOUT,
        )
    print(f"{name}: Codex exited {result.returncode}", flush=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path, help="Fresh directory under node_modules/.cache/lazy-blocks-evals/")
    parser.add_argument("--jobs", type=int, default=2)
    parser.add_argument("--only", action="append", help="Run just this variant-case pair")
    args = parser.parse_args()
    root = args.output.resolve()
    scratch = (HERE.parents[2] / "node_modules/.cache/lazy-blocks-evals").resolve()
    if scratch not in root.parents:
        parser.error(f"Choose a fresh output directory under {scratch}")
    root.mkdir(parents=True, exist_ok=True)
    cases = json.loads((HERE / "prompts.json").read_text())
    jobs = [
        (case, variant, root)
        for case in cases
        for variant in ("without", "with")
        if not args.only or f"{variant}-{case['id']}" in args.only
    ]
    with ThreadPoolExecutor(max_workers=args.jobs) as executor:
        list(executor.map(run_case, jobs))


if __name__ == "__main__":
    main()
