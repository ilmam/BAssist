---
name: spine-ready
description: "This skill should be used before implementing a feature or requirement, or when the user asks \"is this ready to build\", \"can I start on FE-004\", \"check the build gate\", or runs /spine-ready.\n"
argument-hint: "[feature or requirement code]"
---

# Build gate check

Decide whether one solution item may be built, using the build gate from the need-spine skill.

1. Find the item. Use `list-records` with `search` set to the code or title given (try `Feature`, then `FunctionalRequirement`, then `NonFunctionalRequirement`). If several match, ask which.
2. Call `get-lineage` for it and `get-record` for its status.
3. Check all five conditions:
   - **Lineage complete**: linked to a stakeholder need, which links to an objective, which links to a business need.
   - **Acceptance present**: a feature has at least one scenario; a requirement has acceptance criteria.
   - **Agreed**: the item and its acceptance are agreed, not draft or needing revision.
   - **No comments waiting**: `open_comments` in the lineage result is 0. It counts threads that are open (waiting for an answer) and answered (waiting for `/spine-apply`). If it is not 0, show them with `list-comments` for the record. Threads that are implemented do not block; mention them as waiting for verification.
   - **No open assumptions** that concern the item (`list-records` on `Assumption`).
4. Answer first with **Ready** or **Not ready**, then one line per condition.
5. If not ready, list exactly what is missing and offer to close each gap now. Do not write implementation code.
6. If the user chooses to waive the gate, require them to name the item, then record the waiver as an open `Assumption` ("Waived: <what was skipped>, by <who>, <date>") before continuing.
