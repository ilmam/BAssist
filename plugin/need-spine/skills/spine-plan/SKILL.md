---
name: spine-plan
description: "This skill should be used after /spine-ready passes and before any implementation code, to turn an agreed feature or requirement into a written technical plan that lists every file to create, change or delete: \"plan FE-004\", \"write the implementation plan\", \"design before I code\", \"what files will this touch\", or runs /spine-plan. Runs in the code project and writes docs/design/<CODE>.md.\n"
argument-hint: "[feature, FR or NFR code]"
---

# Plan the build: design first, in words

`/spine-ready` says the spec may be built. `/spine-pull` brings the Gherkin down. This skill sits between them and the first line of code: it produces the **plan**, a short document in the code project that says how this item will be built and exactly which files it will touch. Code is then written *to the plan*. If a session crashes, a fresh one reads the plan and the spec and carries on.

The spec says **what** (BAssist owns it). The plan says **how** (the code project owns it). Never copy the spec into the plan; point to it by code.

No code is written by this skill. Short pseudocode is fine; prose and a simple block diagram are better.

## Before you start

1. Run the build gate for the item (`/spine-ready`). If it is not ready, stop and say what is missing. A plan for an unagreed spec is wasted.
2. Read `.need-spine.json` for the project binding, and the project's `CLAUDE.md` for platform conventions.
3. Pull the spec: `get-lineage`, `get-record`, `get-gherkin` for the item, and the business rules, constraints and open assumptions that govern it. Pull the feature files with `/spine-pull` if they are missing. If the project has a current spine checkout (see "Reading the requirements" in the need-spine skill), read `features/FE-<n>.md` and `guardrails.md` instead; open assumptions still come live from `list-records`.
4. **Read the code.** Look at the folders the work will touch and at one existing feature built the way this one should be. Do not plan from memory or from the spec alone: a plan that names files you have not opened will be wrong.

## How to plan (interview, then write)

Follow "How to ask" in the need-spine skill. In short: you propose the first design yourself, in prose, and the user argues with it.

1. **Say what you understood** about the problem and the current system, in a few sentences, and let the user correct it. If they say "that is not how it works", ask which file shows how it works, and read it.
2. **Propose the approach.** Name the main pieces and how they fit. Explain why, not only what. Then give at least one **real alternative** you considered and why you did not choose it. If you can think of none, say so; do not invent a weak one to fill the section.
3. **Challenge it yourself.** Before the user reviews it, list what in your plan could be wrong, what depends on an open assumption, and what you could not check.
4. **Argue until settled.** Do not rush this. A change of approach now is cheap; after code it is not.

Do not decide business questions. Where the spec is silent, log a gap row (see need-spine, "When the requirements are silent") and either carry on with a clearly labelled default or stop on that point.

## The plan file

Write `docs/design/<CODE>.md` (create the folder if needed). Write one section at a time and read each back to the user; do not produce the whole file in one go. Use exactly these sections, in this order:

```markdown
# Plan: <CODE> <title>

**Item:** <CODE>
**Spec revisions:** SC-12 @rev:ab12cd34ef56, SC-13 @rev:...   (copied from get-gherkin; shows what the plan was written against)
**Spec:** features/FE-4.md@3fa9c2d41b7e08aa   (only with a spine checkout: a line of the form `Spec: <path>@<hash>`, the file and its hash from MANIFEST.json, so /spine-verify can tell whether the requirements changed since this plan)
**Status:** draft | reviewed | approved

## Problem
Three to five sentences in plain language. Enough for someone who has not read the spec.

## Technical plan
How the pieces fit. Prose, with a block diagram if it helps. Reference spec records by code (FR-003, BR-002, SC-12) instead of repeating them.

## Alternatives considered
Each real option you weighed and rejected, and why. These stop later sessions from re-proposing them. If none were weighed, write "None considered" and say why.

## Files

| Action | Path | Why | Scenarios |
|---|---|---|---|
| create | src/Bids/PlaceBid.cs | The command that places a bid | SC-12, SC-13 |
| change | src/Bids/BidList.cs | Show the new bid | SC-13 |
| delete | src/Old/Legacy.cs | Replaced by PlaceBid | |

## Risks and open points
What could go wrong, which assumption this relies on, and what is still undecided.
```

Rules for the **Files** table (the `spine-verify` script reads it):
- One row per file. **Every** file that will be created, changed or deleted is listed, including tests, migrations, configuration, and generated or registration files (DI, routes, menus). If you are unsure whether something will change, read it and decide; do not leave it out.
- `Action` is exactly `create`, `change` or `delete`. `Path` is relative to the code project's root, with forward slashes.
- `Why` is a reason, not a restatement of the file name.
- `Scenarios` lists the `SC-n` codes the file helps prove or implement. Every scenario of the feature must appear in at least one row; a scenario with no file against it will not be built.
- The table is the contract. If during the build you find you must touch a file that is not in the table, **stop, add the row with its reason, tell the user, then continue.** Do not change it quietly.

## Check the plan with fresh readers

Do not call the plan ready on your own reading. Run `/spine-goldfish <CODE> --plan docs/design/<CODE>.md`: fresh readers see the spec, the plan and the files it names, and answer whether they could implement it correctly in one pass and what is missing. Answer their questions in the plan (or as gap rows if only a person can decide) and repeat until what they raise is a nit.

Then show the plan to the user and get their review. Only the user moves `Status` to `approved`.

## Then build

Implement the plan, tests first where the stack allows, citing codes in test names and commits (`FR-003 / SC-012`). If a session ends, the next one starts with: *read `docs/design/<CODE>.md`, the spec, and the files it names; tell me where we are.*

When the work is done, run `/spine-verify` with `--plan docs/design/<CODE>.md --base <the branch you started from>`. It lists files that changed but are not in the plan, planned files that did not change, and scenarios no planned file covers. These are warnings, not blocks: they are questions to answer, either by correcting the plan or by correcting the code.

## Small changes

A typo fix, refactor or dependency bump that changes no specified behaviour needs no plan. Say so and proceed. A change to an existing item (`/spine-change`) gets its plan revised, not rewritten: change the rows, update `Spec revisions`, and note why in `Risks and open points`.

## Honest limits

- The plan is the model's and the user's best reading of the code on the day it was written; code review still decides whether it was followed well.
- The check compares file lists, not meaning. A planned file can change in a way the plan did not intend.
- Files outside version control, and files the repository ignores, are not seen by the comparison.
