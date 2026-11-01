---
name: spine-status
description: "This skill should be used when the user asks for the status, readiness, gaps or health of a project's requirements, for example \"spine status\", \"how ready is the project\", \"what are the gaps\", \"what's blocking the build\", or runs /spine-status.\n"
argument-hint: "[project name or code]"
---

# Spine status

Report where a project stands on the Need Spine.

1. Identify the project. Use the argument if one was given, then `.need-spine.json` if the code project has one; otherwise call `list-projects` and, if there is more than one, ask which.
2. Call `get-readiness` for it.
3. Report, most severe first:
   - the overall score and the progress of each lineage level;
   - critical gaps, then warnings, each with its count;
   - leave out info-level items unless nothing else is wrong.
4. Call `list-comments` for the project and report its `counts` by who has to act:
   - **open**: waiting for a person to answer, and on which records;
   - **answered**: decisions waiting to be applied (suggest `/spine-apply`);
   - **implemented**: applied, waiting for a person to verify and close.
5. If the gap log exists in the code project (`docs/requirements-gaps.md` unless `.need-spine.json` names another), say how many rows are not yet filed.
6. For the two or three gaps that matter most, name the specific records. Use `get-traceability` with `orphans_only` or `list-records` to find them.
7. End with the single most useful next step and offer to do it.

Keep it short: a few lines and one small table at most. Do not change anything in BAssist.
