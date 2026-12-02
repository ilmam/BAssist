---
name: spine-guardrails
description: "This skill should be used to install or update the delivery guardrails in a code project, at any stage, including one that is already half built: \"install the guardrails\", \"add the delivery checks\", \"set up the commit hook and CI checks\", \"update the guardrails\", \"adopt the guardrails in this project\", or runs /spine-guardrails. It is also the last step of /spine-init.\n"
argument-hint: "[--ci github|azure|none]"
---

# Install the delivery guardrails

The guardrails are three controls that hold on every project: tests that cover every requirement and scenario, code review against the framework's conventions, and no fact living only in a comment. This skill installs the files that enforce them: the document, the check runner, the scenario-coverage check, the git hook, a CI template, the gap log and a pull request template.

It works at any stage. A new project gets everything switched on. A project that is already under way gets the same files, but today's gaps are frozen in a baseline, so the first commit is not blocked by old work and only new gaps fail.

The installer is `templates/guardrails/install.sh` in this plugin (two folders up from this skill, then `templates/guardrails`). Run it with `sh`, from the project root or with `--target`. It writes nothing unless `--apply` is given.

## Steps

1. **Check the project is a git repository.** The hook and the pending-change checks need it. If not, say so and stop.
2. **Dry run.** Run `sh <plugin>/templates/guardrails/install.sh --target <project root>` and show the output unchanged. It reports the stack it detected, whether the project already has commits and feature files, and each file as `create`, `same`, `update`, `keep`, `append` or `SKIP`.
3. **Settle three choices with the user** (ask all at once):
   - CI system: GitHub Actions, Azure Pipelines or none. This copies one template to `scripts/ci/`; wiring it into the pipeline is theirs.
   - Stack: confirm the detected one, or name another. A wrong guess only affects the starting `.spine-checks`.
   - Whether to turn on the commit hook now. It changes how every commit behaves, so never do it without a yes.
4. **Apply.** Run the same command with `--apply`, `--ci <choice>` and, if the user named one, `--stack`. Show what it did.
5. **Read the result honestly.**
   - `SKIP` lines are files the project changed. Leave them; offer a diff against the plugin's version so the user decides.
   - If no feature files exist yet, say the coverage check is not on, and that `/spine-pull` followed by `/spine-guardrails` again switches it on.
   - If a baseline was written, say how many known gaps it froze and that they appear as warnings, not errors.
   - If the installer reported that git already takes hooks from somewhere else, do not run `install-hooks.sh`; tell the user to add `sh scripts/spine-checks.sh fast` to that hook.
6. **Turn the hook on** only if the user said yes: `sh scripts/install-hooks.sh`.
7. **Prove the chain once:** `git add -A` is not needed; run `sh scripts/spine-checks.sh fast` and show the result. If it fails, report which check and why; do not edit `.spine-checks` to make it pass without telling the user.
8. **Tell the user what is left for them:** commit the installed files as one commit of their own ("Add delivery guardrails"), wire the CI template into the pipeline and make the full tier required for merging, write `CONVENTIONS.md`, and uncomment the formatter and static-analysis lines in `.spine-checks` once the whole codebase passes them.

## Rules

- Never overwrite a file the project changed; the installer already refuses, and so must you.
- Never edit `docs/delivery-guardrails.md` in the project. Local choices go in `CONVENTIONS.md`. A change to the document is a change to the plugin.
- Never lower a check to get a green run. A check the old code cannot pass belongs commented out in `.spine-checks`, with the user told, or in the baseline.
- `.spine-checks`, `docs/requirements-gaps.md` and `.github/pull_request_template.md` belong to the project after the first install; the installer never touches them again.
- Commit nothing yourself unless the user asks.

## Updating

Run the skill again after the plugin is updated. The record `.spine-guardrails` holds the installed version and a checksum for each managed file; files that still match their checksum are brought up to date, anything else is listed and left alone. The session reminder tells the user when the project's copy is older than the plugin's.
