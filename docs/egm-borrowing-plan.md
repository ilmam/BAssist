# Plan: borrowing from the Elephant-Goldfish Model

**Drafted:** 2026-11-19
**Status:** Draft for review. Nothing here is built.
**Source:** Dave Rensin, "Elephants, Goldfish and the New Golden Age of Software Engineering" (Medium, April 2026).
**Principle:** Encourage, don't police. Every new check is a soft gap or a skill step, never a hard block.

## What we are borrowing, and what we are not

BAssist already makes the article's central bet: the written design is the artifact that matters, and it comes before code. Our spine is more structured than the article's free-form design doc (lineage, readiness, traceability, `@rev` hashes). So we borrow **five habits**, not the framework.

| Article idea | Where BAssist stands today | What we borrow |
|---|---|---|
| Goldfish comprehension test: a fresh session must explain the spec from the doc alone | `spine-verify` reviews tests against the spec, after code. Nothing tests the spec by itself | A spec-only Goldfish check before build |
| Critic review and implementation-readiness Goldfish | `spine-ready` checks structure (lineage, status, comments, assumptions), not whether a stranger could build from it | Two more Goldfish prompts, run by skill |
| "Alternatives": rejected options kept as guardrails | Parked as "Ideate: options considered and why one was chosen" in [`backlog-priorities.md`](backlog-priorities.md) | Record rejected options and why |
| AI proposes the first design, human argues; no code in the interview | `need-spine` interrogates, but the wording is ours | Make the interrogation stance explicit in the skill |
| Detailed implementation plan listing every file to create or change | BAssist cannot know files; the code project can | A plan file in the code project, checked by `spine-verify` |

**Not borrowing:** README "peanuts and hay" hierarchy (`spine-recover` already does the equivalent, with BA questions on top); multi-day design sessions; NotebookLM onboarding (our MCP server and export packs cover it); keeping design docs as free-form markdown (we keep records).

## Phase A: skills only, no BAssist code (about 2 days)

Cheapest and highest value. Ships by editing skills, so no migration and no DB commit needed.

**A1. `spine-goldfish` skill (new).** Input: a feature code or `all`. Steps:
1. Pull the spec with `get-lineage`, `get-gherkin`, and business rules for the feature. Hand a **fresh subagent** only that export, with no repo access and no conversation context.
2. *Comprehension:* "Explain what this is for, who it serves, and what it does. List anything you had to guess."
3. *Critic:* "Assume you are a skeptical reviewer. What is missing, ambiguous, contradictory, or an unstated assumption?"
4. *Readiness:* "Could you implement this in one pass? What would you ask?"
5. File every guess, ambiguity and question as a row in `docs/requirements-gaps.md`, then `/spine-feedback` posts them as comments on the right record. Findings are questions for the analyst, never spec changes (same rule as the `spine-verify` third eye).
6. Write `spine-goldfish-report/report.md` with the spec `@rev` it ran against, so a later change shows the check is stale.

Success: a fresh agent restates a feature correctly, and the guesses it lists are all filed.

**A2. Interrogation stance in `need-spine` and `spine-change`.** Add explicit wording: the agent asks, challenges and says "why do you think that?" before proposing; it proposes the first solution itself so blind spots show; when it starts agreeing, it switches to critic mode; no code during the interview. Also: record unknowns as open Assumptions (already the rule), never fill them in.

**A3. `spine-ready` hint.** Print "Goldfish check: none / stale / passed at @rev" as an information line only. Does not block.

## Phase B: build-side plan file (about 2 days, skills + `spine-verify` script)

**Built 2026-12-02 (plugin 0.6.0), not yet tried on a real feature.** B1 is `plugin/need-spine/skills/spine-plan/`. B2 is `/spine-goldfish --plan` (a section in the goldfish skill, not a separate skill). B3 is `--plan` and `--base` on `trace_check.py`, with 11 tests in `skills/spine-verify/tests/`. Differences from the sketch below: the plan's Files table has a fourth column, the scenarios each file serves, so a scenario with no planned file is also a warning; and the comparison uses the git fork point with `--base`, so work merged to main later is not counted. "Alternatives considered" is written by hand in the plan for now; it will be fed from records if Phase C is built.

**B1. `/spine-plan` skill (new), runs in the code project.** After `/spine-ready` passes, writes `docs/design/<FE-code>.md` with: problem (from the need), technical plan, **alternatives considered** (pulled from Phase C records once they exist), and the detailed list of every file to create or change with a reason. This is the article's section order, but the first two sections are generated from the spine, so we do not restate them.

**B2. Plan file goes through a Goldfish too.** Reuse A1's implementation-readiness prompt against the plan file plus the files it names.

**B3. `spine-verify` checks plan against diff.** Extend `plugin/need-spine/skills/spine-verify/trace_check.py`: files changed but not in the plan, and planned files not touched, are warnings in `report.md`. Warnings, not blockers.

## Phase C: record alternatives in BAssist (about 3 to 4 days)

**Deferred 2026-12-02 (owner's decision).** Not started. `/spine-plan` already records "Alternatives considered" in `docs/design/<CODE>.md`, so the reasoning is kept without app changes. Revisit after `/spine-goldfish` and `/spine-plan` have been used on a real feature and there is evidence that people want alternatives visible in BAssist.

This is the only phase that changes the app. Do it after A and B prove the habit is used.

**Decision to make first (see open questions):** a text field or a structured record.

- **C1, light option:** add `alternatives_considered` (text) to Feature and Functional Requirement. One migration, shows on the page, exported and returned by MCP `get-record` / `get-lineage`. Cheap, ships in a day, but not queryable.
- **C1, structured option (recommended once A and B are used):** a `SolutionOption` guardrail entity: subject (Feature, FR or NFR), option, why rejected, who decided, date. Pattern follows the Risk subject-linking design in [`phase-2-todo.md`](phase-2-todo.md) §1, so it should wait for that slice or reuse its polymorphic link.

Work items for either option:
1. Migration, model, Data class, repository, controller, config entries (`config/crud.php`, `config/navigation.php`, `config/entity_icons.php`, `lang/en/ui.php`). Per memory: **commit `database/database.sqlite` before migrating.**
2. MCP: `describe-entity` and `create-record` pick it up through the entity config; check `app/Mcp/Servers/BAssistServer.php` for anything entity-specific.
3. Export pack: add an "Options considered" block to the feature artifact so the data dictionary and packs carry it ([`ProjectExportService.php`](../app/Services/ProjectExportService.php)).
4. Readiness: one **soft** item in `ProjectReadinessService` via `item(key, label, count, 'info'|'warning', url)`: "Features with no recorded alternatives". Same tone as the other soft gaps; never `critical`.
5. Tests in `tests/Feature` following `ScreenFlowTest.php` as the pattern; update `docs/mcp.md` and `docs/ux-features.md`.

## Phase D: later, only if A to C are used

- Store the Goldfish result in BAssist (stamp with `@rev`, show on the feature page and in readiness as an info line) instead of a report file. Needs a small entity or field; wait for evidence that the report-file version is read.
- Fold Goldfish findings into the same RTM and export as other gaps.

## Pilot and measures

Pilot on one live feature in a real project (a feature with scenarios, preferably with a UI design), not on a toy. Record, per phase:

- Goldfish **guesses and ambiguities found** per feature, and how many were real spec gaps (the article reports roughly 30 percent of critic suggestions are worth keeping; expect similar).
- Whether findings went through `/spine-feedback` and came back answered.
- Time added per feature. If A1 costs more than about 20 minutes of attention per feature, shrink it.
- Whether anyone used the recorded alternatives to settle a later argument. If nobody does, stop at C1 light.

## Order, effort, risk

| Phase | Effort | Touches app code | Risk |
|---|---|---|---|
| A skills | about 2 days | No | Low. Edits to skills, easy to revert |
| B plan file | about 2 days | No (skill and script) | Low. Warnings only |
| C alternatives | 3 to 4 days | Yes (migration, entity, export, readiness) | Medium. New entity; follow the commit-DB-first rule |
| D stored results | later | Yes | Decide after the pilot |

The Phase A skills live in the `need-spine` plugin and `.claude/skills/`. Check where the plugin source is kept before editing, since the repo only holds `spine-verify` and `spine-recover` under `.claude/skills/`.

## Open questions

1. Alternatives: text field now, or go straight to a `SolutionOption` entity? (Recommend: start with the text field only if Phase C must ship before the Risk linking slice; otherwise wait for the structured version.)
2. Should the Goldfish run on a different model from the one that wrote the spec? `spine-verify` already asks for an independent reviewer; reuse that rule.
3. ~~Where does the `need-spine` plugin source live?~~ Answered 2026-12-02: it was `ILMAM/need-spine-plugin` (its own repo). Phase A was written there as plugin 0.5.0 and committed. It now lives in this repo at `plugin/need-spine/` (branch `plugin-in-repo`), history kept; see [`mcp.md`](mcp.md#the-need-spine-plugin-lives-in-this-repository).
4. Do we want the Goldfish result visible to stakeholders in the export, or only to the BA?
