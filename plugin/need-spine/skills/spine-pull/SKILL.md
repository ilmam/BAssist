---
name: spine-pull
description: "This skill should be used when the user wants the specifications from BAssist brought into the code project, for example \"pull the Gherkin\", \"bring the feature files in\", \"sync the scenarios\", \"update the feature files\", or runs /spine-pull.\n"
argument-hint: "[feature code, or 'all']"
---

# Pull feature files

Write the Gherkin held in BAssist into the code project as `.feature` files.

1. Identify the project (`.need-spine.json` if present) and what to pull: one feature (`get-gherkin` with `feature_id`) or every feature (`get-gherkin` with `project_id`).
2. Find where feature files live in this repository: `features_dir` in `.need-spine.json` if present; otherwise look for existing `.feature` files; otherwise ask once and suggest `features/`.
3. Write each document to that folder under the `filename` BAssist returns. Write the Gherkin exactly as returned; do not reword steps.
4. If a file already exists and differs, show what changed before overwriting. BAssist is the source of truth: if the local file has edits that are not in BAssist, stop and ask whether to push them to BAssist first.
5. Report the files written, and which existing step definitions or tests no longer match.

Never edit scenarios only in the code project. A change to behaviour starts in BAssist.
