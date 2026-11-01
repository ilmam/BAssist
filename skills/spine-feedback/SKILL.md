---
name: spine-feedback
description: "This skill should be used to send findings from delivery back to the requirements: \"file the gap log\", \"run the gaps\", \"raise a finding\", \"send this back to the BA\", \"the spec doesn't say\", or runs /spine-feedback. It posts each unfiled row of docs/requirements-gaps.md as a comment on the record it concerns, exactly once.\n"
argument-hint: "[gap-log file, default docs/requirements-gaps.md]"
---

# File findings in BAssist

Post the findings logged during delivery as comments on the records they concern. A finding is a note for people, not a new record: the answer goes into existing artefacts, written by an analyst.

This command only posts comments. It never creates, changes or deletes requirements, rules, assumptions, scope items or change requests, and it never closes a thread. Acting on the answers is a separate command, `/spine-apply`.

## The log

`docs/requirements-gaps.md` in the code project (or the file named as `gap_log` in `.need-spine.json`) is a temporary inbox. Its layout:

```
| # | Area | Gap / question | What the app does today | Suggested default | Decision | Status | Filed |
```

- `#` is a stable reference (G-01, G-02…) and is never reused or renumbered.
- `Status` is open or decided.
- `Filed` is empty until the row has been posted; then it holds the record and thread, for example `FR-012 #48`.

If the file has no `Filed` column, add it before doing anything else.

## Posting exactly once

Running this command again must never produce a second comment for the same row. Three checks, in this order:

1. **The file.** Skip every row whose `Filed` column is not empty.
2. **BAssist.** Before posting anything, call `list-comments` for the project with `state: all` once. Any row whose reference (for example `G-04`) already appears at the start of a comment is already filed: write that thread into its `Filed` column and skip it.
3. **The tool.** `add-comment` returns `already_posted: true` when the same text is already on the record. Treat that as filed, record it, and do not post again in a different wording.

Never reword a finding in order to post it again. To add information to a filed finding, reply on its thread with `reply_to`.

## Steps

1. Read the log. Set aside rows already filed, and rows that are not requirements matters: test data, development or test tooling and access, anything about the plugin, tokens or the filing process, and plain bugs where the code simply did not match a written requirement. Mark each of those `not a requirement` in its `Filed` column so it is not reconsidered on the next run.
2. Run checks 1 and 2 above.
3. For each remaining row, choose the record it belongs on. Prefer the most specific record that exists:
   - the requirement, feature, business rule or other record the finding is about;
   - if nothing covers it yet, the nearest parent: the stakeholder need, then the business need;
   - a scenario's finding goes on its feature;
   - a project-wide matter (time zone, languages, retention, concurrency) goes on the `Project`.
4. Show the user the full mapping as a table (reference, finding, record) plus the rows being skipped and why. Post nothing until they confirm.
5. Post one comment per row with `add-comment`, in this shape:

   ```
   Finding: G-04 <the question the requirements do not answer, in one sentence>
   Observed: <what the system does today>
   Suggested: <the suggested default>
   Evidence: verified | unverified
   ```

   If the row already has a decision from the user, add a line `Decided: <decision>` so the analyst only has to record it.
6. After each successful post, write the record and thread id into that row's `Filed` column immediately, before posting the next one. If the run is interrupted, the file then shows exactly what was done.
7. Report: posted, already filed, skipped. Do not delete the file or its rows.

## A single finding

To raise one finding without the log, follow steps 3 to 5 for it, after checking `list-comments` on the target record.

## What comes back

A filed finding is an **open** thread. When a person replies with the decision it becomes **answered**, and `/spine-apply` picks it up: requirements first, then tests and code, then a report on the thread, which makes it **implemented**. A person verifies and closes it.
