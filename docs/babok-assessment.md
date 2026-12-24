# BAssist assessed against BABOK v3

**Date:** 2026-11-30
**Applies to:** `origin/master` at commit `479b8b0` (2026-11-10)
**Status:** Findings only. No fixes have been made.

## Version note

The first pass was done on a local checkout at `161f7c5` (2026-10-08), 82 commits behind `origin/master`. The findings were then rechecked against `479b8b0`:

- Defects D1–D4 and the five citation errors were rechecked in the `479b8b0` code. All are still present; D1 is now narrower.
- The coverage table and other gaps were updated only for the changes listed under "What changed since the first pass". The rest of the newer code was **not** reviewed again.
- Sample data counts come from the older local database.

## Verdict

BAssist is a strong tool for **tracing and specifying requirements**, but it covers only part of the BABOK lifecycle. Its biggest problem is that "Agreed" does not reliably mean approved.

## Method and limits

- Based on reading the code, project docs and help files, plus read-only database counts.
- The app was **not** run and the tests were **not** run. The defects below were **not reproduced** in the running app.
- Compared mainly against BABOK task purposes and elements, not the full text of every task or technique.
- Chapters 9 (competencies) and 11 (perspectives) are not assessed.
- Usability, security and code quality were out of scope.
- Ratings are judgment calls. BABOK is a guide, not a compliance standard.

## Coverage by knowledge area

| Knowledge area | Rating | What exists | What is missing |
|---|---|---|---|
| 3 Planning and Monitoring | Weak | Role permissions, project guest access, stakeholder type, influence and interest, governance package | BA approach, collaboration and communication needs, decision authority, performance review (3.1, 3.2, 3.5) |
| 4 Elicitation and Collaboration | Weak | Brief (the ask as received, with source and attachments), comment threads, mentions, exports | Records of elicitation activities and results, confirmation against sources (4.1–4.3) |
| 5 Life Cycle Management | **Strong, with defects** | Traceability matrix, history, MoSCoW, change requests, approvals, agreement gate | Dependencies between requirements, priority rationale, reuse |
| 6 Strategy Analysis | Partial to good | Current state, future state, change strategy, needs, objectives, scope, risks | Gap analysis, enterprise readiness, risk tolerance, strategy versions |
| 7 Analysis and Design Definition | **Good** | Functional, non-functional and Gherkin requirements; process, state, C4, data and screen models | Quality checks (7.2), design options and value recommendation (7.5, 7.6) |
| 8 Solution Evaluation | **Absent in the app** | Acceptance plan, success measure as free text | Baseline, target and actual values, run results, limitations, recommendations |

On the requirements classification schema (2.3), business, stakeholder and solution requirements are covered. **Transition requirements** have no type of their own.

## What changed since the first pass

- **Brief entity:** records the incoming ask above the project (`docs/brief-entity.md`).
- **Agreement gate:** an existing feature needs a live scenario, and a functional or non-functional requirement needs acceptance criteria, before it can become Agreed (`HasEntityStatus`, `agreementBlockers`).
- **Stakeholders:** type and influence/interest levels are now fixed lists. A RACI matrix (10.43.3) is built but hidden (`docs/raci-matrix.md`).
- **Delivery guardrails:** scenario codes (`SC-n`), a scenario-to-test coverage script and a `spine-verify` skill trace scenarios to tests outside the app (`docs/delivery-guardrails.md`).
- **Other:** project guest access, deprecated items left out of the traceability matrix and export, and a ranked backlog (`docs/backlog-priorities.md`).

## Strengths

- Clear lineage from business need to objective, stakeholder need, solution requirement and scenario, with orphan and coverage gaps shown (5.1, 7.4).
- Actionable readiness checks, including open assumptions, untreated critical risks and unanswered comments.
- Collaboration built into records: comment threads show who has to act next, and approvers close them.

## Defects to fix first (5.4, 5.5)

### D1. Approval can be bypassed

- **Where:** [`QuickActionsController::update` and `bulkUpdate`](../app/Http/Controllers/QuickActionsController.php) (from line 105), and the status field on the edit form (for example `status_id` in `app/Data/StakeholderNeedData.php` and `app/Data/FunctionalRequirementData.php`).
- **What happens:** Anyone with update permission can set a status to Agreed. No approve permission or approval record is needed.
- **Partly mitigated:** The agreement gate blocks features and functional or non-functional requirements that lack a scenario or acceptance criteria. It checks completeness, not who is approving. Stakeholder needs have no blockers. Records created directly as Agreed are not checked.
- **To confirm:** whether the AI-assistant update path (`app/Services/EntityRecordService.php`) can set `status_id` too.
- **Evidence from the older local database:** 42 Agreed items (17 stakeholder needs, 2 features, 18 functional and 5 non-functional requirements) and 0 approval records. This may be seeded data or data older than the approval feature.

### D2. Scenario changes do not reset approval

- **Where:** [`app/Models/Scenario.php`](../app/Models/Scenario.php)
- **What happens:** `Scenario` has neither `#[Tracked]` nor `#[Approvable]`. An approved feature's behaviour can change with no history entry and no re-approval.

### D3. Change requests leave stale approvals

- **Where:** [`ChangeRequestTaintService::approveAndTaint`](../app/Services/ChangeRequestTaintService.php) (around line 120)
- **What happens:** The query-builder bulk update sets Need Revision without firing model events, so no history is written and the old approval stays current. `ApprovalService::awaitingReview` skips items with a current approval, so the item stays out of the review queue until someone edits its content.

### D4. Impact analysis is narrow (5.4.4.2)

- **Where:** [`ChangeRequestTaintService::candidatesFor`](../app/Services/ChangeRequestTaintService.php)
- **What happens:** A change request covers one stakeholder need and only its Agreed functional requirements, non-functional requirements and features. It skips scenarios under other features that cover the need, process steps and screens.

## Wrong BABOK citations

| Where | Says | Should be |
|---|---|---|
| `config/babok_documents.php` line 70; `lang/en/ui.php` lines 64 and 705 | 7.4 Define Design Options | 7.5 has that name; process and state models belong to 7.1 |
| `config/babok_documents.php` line 77 | Technique 10.6 | 10.1 Acceptance and Evaluation Criteria |
| `resources/help/business_rules.md` line 39 | Technique 10.5 | 10.9 Business Rules Analysis |
| `resources/help/features.md` line 57 | 7.2 Specify and Model Requirements | 7.1 |
| `resources/help/stakeholders.md` line 30 | Technique 10.42 | 10.43 Stakeholder List, Map, or Personas |

Also worth a look: `resources/help/readiness.md` describes enterprise readiness and solution limitations (6.4, 8.3, 8.4), but the dashboard mainly measures how complete the records are. `config/babok_documents.php` line 77 also files acceptance criteria under 7.2 Verify Requirements; check whether 7.3 (measurable evaluation criteria) fits better.

## Other gaps, by BABOK task

| Task | Gap |
|---|---|
| 3.2 | No stakeholder attitude, decision authority or communication needs; RACI is hidden |
| 3.4 | Requirements lack attributes such as source, owner, rationale, risk, stability and complexity (source exists on assumptions, constraints and business rules) |
| 5.1 | No dependency links between peer requirements |
| 5.3 | MoSCoW priority only, with no recorded basis or rationale |
| 5.5 | One decision supersedes the previous one, so there is no multi-stakeholder sign-off; approvers are app users, not linked to stakeholders; business needs and objectives are not approvable |
| 6.3 | Risks link only to the project, not to requirements; no risk tolerance |
| 7.2 | Structural completeness checks only; no checklist for quality characteristics; statuses do not separate verified from validated |
| 7.3 | Success measure is optional free text; acceptance criteria are required only at agreement |
| 8.1–8.5 | No performance measurement, run evidence, limitation analysis or recommendations in the app |

## Suggested order of work

1. **Make approval trustworthy:** restrict Agreed to approvers, cover scenarios, and record change-request status changes (D1–D3), then widen impact analysis (D4).
2. **Correct the citations.**
3. **Close the value loop:** give objectives a baseline, target and actual value, then add acceptance run evidence and test links (8.1, 8.2).
4. **Finish risk-to-requirement linking** (ranked first in the backlog) and add dependencies between requirements.
5. **Add quality checklists** for requirements (7.2).
6. **Then consider** elicitation records and design options. Skip BA planning unless users ask for it.

[`phase-2-todo.md`](phase-2-todo.md) and `backlog-priorities.md` already cover test links, run evidence, risk linking and strategy versions. The approval defects and citation errors did not appear in the backlog files that were read.

## Picking this up

On the other machine, update to the latest `master`, then ask:

> Read docs/babok-assessment.md, reproduce D1–D3 with tests, then fix them.
