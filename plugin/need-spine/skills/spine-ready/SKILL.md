---
name: spine-ready
description: "This skill should be used before implementing a feature or requirement, or when the user asks \"is this ready to build\", \"can I start on FE-004\", \"check the build gate\", or runs /spine-ready.\n"
argument-hint: "[feature or requirement code]"
---

# Build gate check

Decide whether one solution item may be built, using the build gate from the need-spine skill.

1. Find the item. Use `list-records` with `search` set to the code or title given (try `Feature`, then `FunctionalRequirement`, then `NonFunctionalRequirement`). If several match, ask which.
2. Call `get-lineage` for it and `get-record` for its status.
   If the project has a spine checkout, first confirm it is current (`get-checkout-status` against `MANIFEST.json`; refresh with `/spine-checkout` if not), then read the lineage, status, acceptance and governing rules from `features/FE-<n>.md` (or `requirements.md`) and `guardrails.md` instead of calling `get-record` and listing the rules. Still call `get-lineage` for `open_comments`, and `list-comments` and `list-records` on `Assumption` below: comments and assumption status are always read live (see "Reading the requirements" in the need-spine skill).
3. Check all five conditions:
   - **Lineage complete**: linked to a stakeholder need, which links to an objective, which links to a business need.
   - **Acceptance present**: a feature has at least one scenario; a requirement has acceptance criteria.
   - **Agreed**: the item and its acceptance are agreed, not draft or needing revision.
   - **No comments waiting**: `open_comments` in the lineage result is 0. It counts threads that are open (waiting for an answer) and answered (waiting for `/spine-apply`). If it is not 0, show them with `list-comments` for the record. Threads that are implemented do not block; mention them as waiting for verification.
   - **No open assumptions** that concern the item (`list-records` on `Assumption`).
4. Answer first with **Ready** or **Not ready**, then one line per condition.
   After those, add one extra line, **Goldfish check**, for information only. It is not a sixth condition and never changes the answer. Look for `spine-goldfish-report/<CODE>.json` in the code project:
   - no file: `Goldfish check: not run (optional, /spine-goldfish)`;
   - file present: compare its `scenarios` (code → `@rev`) with the scenarios from `get-gherkin` for the item. If a scenario was added, removed or has a different `@rev`: `Goldfish check: stale, the spec changed since <date>`. If they match and `status` is `clear`: `Goldfish check: clear at the current scenarios (<date>, run <n>)`. If `status` is `findings filed`: `Goldfish check: findings filed, not yet confirmed clear (<date>)`.
   - for an FR or NFR with no scenarios there is nothing to compare: report the `status` and date and say the check cannot detect later edits to the requirement.
5. If **Ready** and the item is more than a small fix, suggest `/spine-plan <CODE>` as the next step (it is optional). If not ready, list exactly what is missing and offer to close each gap now. Do not write implementation code.
6. If the user chooses to waive the gate, require them to name the item, then record the waiver as an open `Assumption` ("Waived: <what was skipped>, by <who>, <date>") before continuing.
