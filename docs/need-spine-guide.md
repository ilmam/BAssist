# Need Spine: the user and developer guide

How to go from a business problem to working, tested code, and back again when something turns out to be missing.

Covers BAssist with the `need-spine` plugin 0.9.0. December 2026.

---

## 0. How to use this guide

| You are | Read | Then keep open |
|---|---|---|
| New to the method | 1, 2, 3, 5, 13 | 14 Reference |
| Business analyst | 1 to 5, 7, 9, 10 | 7 and 9 |
| Reviewer or stakeholder | 1, 3, 7.4, 7.5 | 9 |
| Developer | 1, 2, 5, 6, 8, 9 | 8 and 14 |
| Lead or manager | 1, 2, 5, 12, 16 | 5 |

**About the examples.** One example runs through the whole guide: customers booking a vehicle service appointment online. It is invented to show the method. None of its records, numbers, rules or outputs come from a real project.

**Words used here**

| Word | Meaning |
|---|---|
| BAssist | The web application that holds the requirements. It is the system of record. |
| Spine | The linked chain from a business need down to the checks that prove it. |
| Record | Any one item in BAssist: a need, a feature, a rule, a scenario. |
| Claude | Claude Code, the AI assistant that reads the spine and helps build from it. |
| Plugin | `need-spine`: the commands and rules that teach Claude the method. |
| MCP server | The connection through which Claude reads and writes BAssist, as you. |
| Code project | The repository where the software is written. |

---

## 1. Why Need Spine

### 1.1 The problem it solves

On a normal project the reasons for the work live in emails, meetings and people's heads. The code is the only complete description of what the system does, and it cannot say why. Three things follow:

- Teams build things nobody can trace to a need.
- "Done" means "the developer thinks so".
- When the business changes its mind, nobody knows what else has to change.

An AI assistant makes this worse if it is given only a short request: it fills the gaps with plausible guesses, fluently and fast.

### 1.2 The three questions

Need Spine exists so that every project can always answer:

1. **Did we build what we said?**
2. **Why does this code exist?**
3. **What do we update when the business moves?**

The answer to all three is the same thing: a chain of linked records, kept current, that code and tests point back to.

### 1.3 The ideas behind it

| Idea | Why it matters |
|---|---|
| **Requirements live in one place.** BAssist is the system of record. Files in the code project are copies. | Two sources of truth drift apart, and nobody knows which one is right. |
| **Soft while shaping, firm at build.** Capture in any order; refuse to code until the item is complete and agreed. | Analysis is messy and should stay free. Code is expensive to undo. |
| **Nothing is invented.** An unknown becomes an open assumption or a question. | A guess written as a requirement looks exactly like a fact a month later. |
| **People decide.** Claude proposes, asks and records. Only people agree records, approve plans and close threads. | Accountability cannot be delegated to a tool. |
| **Change starts on the spine.** Then tests, then code. | Otherwise the requirements describe a system that no longer exists. |
| **Encourage, do not police.** Only the build gate and the verification trace block. Everything else informs. | A method that blocks everything gets worked around. |

The method is aligned with BABOK v3: needs analysis, requirements life cycle management and solution evaluation, kept to the artefacts a delivery team actually uses.

---

## 2. The workflow at a glance

![Need Spine workflow map: BAssist records and people, the MCP server, and the six development phases](need-spine-process-v2.png)

*The workflow map ([PDF](need-spine-process-v2.pdf)). It shows the working loop and the records it runs on. Glossary, decision tables and sequence diagrams are explained in section 4.*

It has three layers:

| Layer | Who works there | What happens |
|---|---|---|
| **BAssist** | Business analyst, stakeholders, reviewers | Needs and requirements are written, linked, discussed and agreed |
| **MCP server** (`bassist`) | The bridge | Claude reads specifications and answers, and sends back gaps and reports. It acts as the signed-in user |
| **Development** | Developer and Claude | Set up, check, plan, build, verify, feed back |

The round trip, in one line each:

1. The analyst writes the need and what follows from it.
2. People agree the items that are ready.
3. The developer checks the build gate.
4. Claude plans; the developer approves.
5. Tests are written from the scenarios, then code.
6. Verification traces every scenario to a test.
7. Whatever the specification did not answer goes back as a comment.
8. A person decides; the requirement is updated first, then tests and code.

---

## 3. The spine

### 3.1 Five levels

```mermaid
flowchart LR
    BN["1. Business need<br/>why"] --> BO["2. Objective<br/>success, measured"]
    BO --> SN["3. Stakeholder need<br/>who must do what"]
    SN --> SOL["4. Solution<br/>feature, FR, NFR"]
    SOL --> AC["5. Acceptance<br/>how we prove it"]
```

| Level | Record | Answers | Example |
|---|---|---|---|
| 1 | Business Need (BN) | What problem or opportunity? | **BN-1** Customers can only book a service by phoning during working hours |
| 2 | Business Objective (BO) | What does success look like, measurably? | **BO-1** 40% of service appointments are booked online within six months of launch |
| 3 | Stakeholder Need (SN) | Who must be able to do what? | **SN-1** A vehicle owner can book and cancel a service appointment at any time |
| 4 | Feature (FE), Functional Requirement (FR), Non-Functional Requirement (NFR) | What must the solution do? | **FE-1** Book a service appointment. **FR-1** Send a confirmation when a booking is made. **NFR-1** Free times appear within 2 seconds for 95% of requests |
| 5 | Scenarios (SC) under a feature; acceptance criteria on an FR or NFR | How do we prove it? | **SC-1** An owner books a free time |

**Why five levels and not just a list of tickets?** Each level answers a question the one below cannot. A ticket says *what*. Without the objective nobody can say whether it worked; without the need nobody can say whether it should exist.

### 3.2 Linking rules

- An objective links to one or more business needs.
- A stakeholder need links to one or more objectives, and to the stakeholders who hold it.
- A feature, FR or NFR belongs to one stakeholder need.
- A scenario belongs to one feature. An FR or NFR carries its own acceptance criteria.

Connect an item to its **immediate parent** first. A higher link can only follow once the nearer one exists.

### 3.3 Getting the level right

People use "need", "objective" and "story" loosely. Test each statement:

| Written as | Problem | Better |
|---|---|---|
| Need: "We need a booking app" | A solution, not a need | "Customers can only book by phoning during working hours" |
| Objective: "Launch online booking" | A deliverable, not an outcome | "40% of appointments booked online within six months" |
| Stakeholder need: "The system has a calendar" | No person, no ability | "A vehicle owner can see free times and choose one" |
| Requirement: "Booking must be fast" | Cannot be tested | "Free times appear within 2 seconds for 95% of requests" |

A **user story** is a functional requirement written in story form, so it goes at level 4.

### 3.4 Codes, statuses and priority

Needs, objectives, stakeholder needs, features, requirements, scenarios, change requests and risks carry a code numbered within the project (BN-1, SC-12, RSK-3). Rules, assumptions and constraints are known by their title.

Stakeholder needs, features, requirements and scenarios have a status. Business needs and objectives do not.

| Status | Meaning |
|---|---|
| `draft` | Being shaped. Not to be built |
| `agreed` | A person has accepted it. May be built if the rest of the gate passes |
| `need_revision` | Sent back, or affected by a change |
| `deprecated` | Retired. Kept for history, never used as input |

Priority is MoSCoW: must, should, could, won't.

Three behaviours of BAssist are worth knowing:

- A feature cannot be agreed without at least one scenario, and an FR or NFR cannot be agreed without acceptance criteria.
- Stakeholder needs, features and requirements are reviewed. **Approve** records who decided and moves the item to agreed; **Request changes** needs a reason, posts it as a comment and moves the item to need revision. Setting these to agreed needs the approve permission.
- Editing the content of an approved item sends it back to draft. It needs approval again.

A scenario has no review button: you set its status on the scenario itself. Approving a feature does not agree its scenarios, so check both.

The reason for all three is the same: "agreed" must mean that a person saw *this* text and knew how it would be checked.

---

## 4. What sits around the spine

### 4.1 Guardrails: the limits on the solution

| Record | Meaning | Example | Where |
|---|---|---|---|
| Business Rule | Policy the business must follow | "Cancelling with less than 24 hours' notice is a late cancellation" | Rules & Assumptions |
| Assumption | Believed true, not proven. open / validated / invalidated | "The workshop system can tell us which times are free" | Rules & Assumptions |
| Constraint | A limit that cannot change | "Customer data stays in the company's own hosting" | Rules & Assumptions |
| Risk | Uncertain event with impact | "Walk-in customers take times that were booked online" | Strategy & Alignment |
| Scope Item | Explicitly in or out | "Out: paying for the service online" | Strategy & Alignment |
| Change Request | A change asked for after agreement | "Fleet customers want to book ten vehicles at once" | Governance & Lifecycle |

**Why record assumptions at all?** Because the honest alternative to inventing an answer is writing down that you do not have one. An open assumption stays visible in the readiness check and holds the build gate for the items it concerns until someone confirms it.

### 4.2 The brief (optional)

A **brief** is the ask exactly as it arrived: an email, a meeting, a document. It sits above projects and moves through received, under review, then approved, declined or on hold.

Never rewrite a brief's wording. A new version of the ask is a new version of the brief. This keeps what was asked separate from what analysis concluded. A project without a brief is normal.

### 4.3 Making words and rules exact

**Glossary.** One agreed name per concept, the other names people use, and the names to avoid.

| Term | Definition | Also called | Avoid |
|---|---|---|---|
| Appointment | A reserved start time for one vehicle at one branch | Booking | Job, ticket |

*Why:* when two words mean one thing, or one word means two, the difference ends up in the code. Claude is told to use glossary terms exactly in names, tests and messages.

**Decision tables** (under Rules & Assumptions). A dense rule written as a sentence hides its missing cases. As a table, they show. Here is the cancellation rule made exact (`-` means any value; hit policy *unique*: exactly one row applies):

| Hours of notice | Owner type | Recorded as | Deposit |
|---|---|---|---|
| 24 or more | - | Cancelled | Returned |
| 0 to under 24 | Fleet | Late cancellation | Returned |
| 0 to under 24 | Private | Late cancellation | Kept |
| After the start time | - | No-show | Kept |

Writing it raises questions the sentence never did: what about exactly 24 hours? after the start time? fleet customers? Each row becomes at least one test.

Add a table only where a rule has several conditions. Most rules read well as a sentence.

### 4.4 Diagrams and design

| Record | Shows | Folder |
|---|---|---|
| Swimlane flow | The business process, who does what in which order | Requirements Modeling > Diagrams |
| State flow | The states a thing can be in and the allowed changes | Requirements Modeling > Diagrams |
| Screen | A wireframe, held as text (PlantUML Salt) | Design |
| Journey | A named path through screens | Design |
| Sequence diagram | The order of calls between people and systems, generated as Mermaid | Design |
| Data dictionary | Fields and their meaning | Design |
| Architecture | How the solution is put together | Design |

**Analysis or design? Use the technology test.** If the business can confirm it without knowing how the solution is built, it is analysis: needs, rules, glossary, process and state flows, requirements, acceptance. If it only makes sense once a solution is chosen, it is design: screens, journeys, architecture, calls between systems, data dictionary.

*Why it matters:* analysis should survive a change of technology. Designs realise requirements; they are not requirements themselves.

A sequence diagram for booking:

```mermaid
sequenceDiagram
    participant O as Vehicle owner
    participant A as Booking app
    participant W as Workshop system
    participant N as Notification service
    O->>A: Choose a free time
    A->>W: Reserve the time
    alt time still free
        W-->>A: Reserved
        A-)N: Send confirmation
        A-->>O: Booking confirmed
    else time taken
        W-->>A: Refused
        A-->>O: Show the remaining times
    end
```

### 4.5 The folders in BAssist

| Folder | Holds |
|---|---|
| Strategy & Alignment | Business needs, objectives, risks, strategic baseline, scope |
| Requirements Modeling | Stakeholders, glossary, stakeholder needs, rules and assumptions, solution requirements, diagrams |
| Design | Screens, journeys, data dictionary, architecture, sequence diagrams |
| Governance & Lifecycle | Change requests, traceability |
| Evaluation & Acceptance | Acceptance test |

Folders guide the work; they do not lock it. Analysis goes back and forth.

---

## 5. Gates: when code may be written

### 5.1 Soft while shaping

Capture things in whatever order they come. When a link is missing, name the gap, propose the smallest draft that closes it, and carry on. Never invent a business fact to close a gap.

### 5.2 Hard at build

A feature or requirement may be built only when **all five** hold:

| Condition | Why |
|---|---|
| 1. Lineage complete: stakeholder need, objective, business need | Otherwise nobody can say why it exists |
| 2. Acceptance present: a scenario, or acceptance criteria | Otherwise nobody can say when it is done |
| 3. The item and its acceptance are agreed | Otherwise you build a draft |
| 4. No comment thread on it is open or answered | An unanswered question, or a decision not yet written in |
| 5. No open assumption concerns it | The design may rest on something false |

A thread marked *implemented*, waiting only to be verified, does not block.

**Exemptions.** Throwaway spikes and prototypes, labelled as such, and fixes that change no specified behaviour (typo, refactor, dependency update).

**Waiver.** Only a person can waive the gate, explicitly, for named items. Each waiver is recorded as an open assumption ("Waived: what was skipped, by whom, date"), so it stays visible until resolved. Impatience is not a waiver.

### 5.3 What blocks and what only informs

| Check | Effect |
|---|---|
| Build gate (`/spine-ready`) | **Blocks** the start of work |
| Scenario-to-test trace (`/spine-verify`) | **Blocks** "done" |
| Delivery guardrails, where installed | **Block** a commit or merge |
| Spec-only reading (`/spine-goldfish`) | Information |
| Plan against what changed | Warning |
| Requirements moved since the plan | Warning |

---

## 6. Setting up

### 6.1 The BAssist server (once)

BAssist needs the MCP endpoint:

```bash
composer require laravel/mcp
php artisan migrate
npm run build
```

Details are in [mcp.md](mcp.md).

### 6.2 Your computer (once)

**Create a token.** In BAssist, open **your name > API tokens**. Read only is enough to review a project. Allow write access if Claude should create records or post comments.
**Set two environment variables**, then restart Claude. On Windows:

```powershell
setx BASSIST_URL "http://localhost:8000"
```

```powershell
setx BASSIST_TOKEN "your-token"
```

**Load the plugin** from the `plugin/need-spine` folder of the BAssist repository (the folder that holds `.claude-plugin/`). From the command line:

```powershell
claude --plugin-dir "C:\path\to\BAssist\plugin\need-spine"
```

Treat the token like a password. Revoke it on the same page if it leaks. The session start reminder and the checkout's file comparison need Node.js; verification, recovery and the coverage check need Python 3.

### 6.3 Each code project (once)

Open the project and run `/spine-init`. It asks which BAssist project the code implements and writes `.need-spine.json`:

```json
{
  "bassist_project": "Service Booking",
  "bassist_project_id": 12,
  "features_dir": "tests/Features",
  "test_command": "dotnet test",
  "gap_log": "docs/requirements-gaps.md",
  "spine_dir": "docs/spine"
}
```

Commit it. It holds no secrets. From the next session, Claude starts with the working rules already in context.

`/spine-init` then offers two things: a first **checkout** of the requirements, and the **delivery guardrails** (section 12).

### 6.4 What goes where

| Place | Holds |
|---|---|
| The plugin | The method: lineage, gates, gap logging, feedback |
| `.need-spine.json` | Which BAssist project, and where a few things are |
| `CLAUDE.md` | Only what is particular to this codebase: conventions, layout, things to avoid |
| BAssist | The requirements |

Do not copy method rules into `CLAUDE.md`. Two copies drift.

### 6.5 Without the connector

The method still works: Claude keeps the spine as Markdown files in a `spine/` folder of the code project. You lose comments, approvals, readiness and history.

---

## 7. For business analysts and reviewers

### 7.1 Shaping a new project

Work down the levels, and go back up whenever you learn something.

| Step | Do |
|---|---|
| 1. Baseline | Stakeholders, the problem, what is in and out of scope, first constraints and assumptions |
| 2. Business needs | State each as a problem or opportunity, not a solution |
| 3. Objectives | A metric, a target and a date for each need |
| 4. Stakeholder needs | Who must be able to do what; set priority |
| 5. Solution | Features, FRs and NFRs under each stakeholder need |
| 6. Acceptance | Scenarios for each feature; criteria on each FR and NFR |
| 7. Guardrails | Rules, assumptions, constraints, risks, as they surface |
| 8. Readiness and agreement | Close the gaps, then agree the items that are ready |

You can do this in the BAssist screens, with Claude, or both. When Claude helps, it is told to interview first: a few questions at a time, to challenge thin reasoning, to propose a first solution draft for you to correct, and never to supply a business fact.

### 7.2 Writing scenarios

A scenario is one concrete example of behaviour.

```gherkin
@need:SN-1
Feature: Book a service appointment

  Scenario: An owner books a free time
    Given the branch has a free time on 12 March at 09:00
    And the owner has a registered vehicle
    When the owner books that time
    Then the appointment is created for that vehicle
    And the time is no longer offered to others
    And a confirmation is sent to the owner

  Scenario: The time is taken while the owner is deciding
    Given the owner is looking at a free time on 12 March at 09:00
    And another customer books it first
    When the owner books that time
    Then no appointment is created
    And the owner is shown the remaining times
```

For each feature, cover:

- the normal path,
- each business rule, both the allowed and the refused case,
- the main failures.

Good scenarios use concrete values, describe what happens rather than which button is pressed, and test one behaviour each.

### 7.3 Checking readiness

The **readiness** view (and `/spine-status`) lists gaps by severity.

| Severity | Typical gaps |
|---|---|
| Critical | Features without scenarios; open assumptions; change requests with no stakeholder need; items needing revision that are still packaged for build; active critical risks; accepted risks with no rationale |
| Warning | Broken links between levels; stakeholder needs with no solution; unconfirmed change requests; comment threads waiting for an answer or for implementation |
| Info | Requirements without acceptance criteria; things not captured yet; threads waiting to be verified |

### 7.4 Reviewing and agreeing

Review in BAssist. For each stakeholder need, feature and requirement: **Approve**, or **Request changes** with a reason. Then set the feature's scenarios to agreed. Comment on anything you doubt. Review copies can be exported and printed with comments as margin notes; comments are never part of the specification itself.

Before agreeing a large or unfamiliar feature, you can ask the developer to run `/spine-goldfish`: readers with no memory of the discussions try to explain the feature from the written specification alone. Whatever they have to guess is something that still lives only in someone's head.

### 7.5 Answering questions from delivery

Questions arrive as comment threads on the record they concern. Reply with the **decision**, not only an opinion:

| Unhelpful | Useful |
|---|---|
| "Good point, let's discuss" | "Refuse a second booking for the same vehicle on the same day. Different days are fine." |
| "Do what makes sense" | "Keep current behaviour. No change." |

Your reply moves the thread to *answered*. When it has been applied you will see a report and the status *implemented*. Check it, then close the thread, or reply to send it back.

---

## 8. For developers

Six phases. The commands are typed in Claude Code, inside the code project. Plain language works too ("is FE-1 ready to build?").

### 8.1 Set up (once)

| Command | When | What it does |
|---|---|---|
| `/spine-init` | New code project | Binds the repository to its BAssist project |
| `/spine-guardrails` | Any stage | Installs the commit hook, checks and CI template; asks first |
| `/spine-recover` | Code exists, requirements do not | Drafts a spine from what the code does (section 11) |
| `/spine-checkout` | Any time | Writes the requirements into `docs/spine/` as read-only files |

**Why a checkout?** Asking BAssist for records one at a time is slow and easy to do incompletely. A checkout is a small set of files Claude can read in a few steps:

| File | Contents |
|---|---|
| `index.md` | Read first: readiness gaps and where every record is |
| `features/FE-<n>.md` | One feature complete: chain, requirements, criteria, Gherkin |
| `need-chain.md` | The lineage |
| `guardrails.md` | Scope, rules, constraints, assumptions, risks |
| `glossary.md`, `decision-tables.md` | Agreed words; rules as tables |
| `design/` | Screens, flows, sequences, data dictionary, architecture |
| `requirements.md` | Requirements no feature file carries |
| `open-items.md`, `retired.md` | Unsettled threads and assumptions; deprecated records |

Commit it with the code: `git diff docs/spine` then shows exactly which requirements moved. Never edit it. Comment status, assumptions at the gate, readiness and every write are always read live from BAssist.

### 8.2 Check

| Command | Answers |
|---|---|
| `/spine-status` | Where does the whole project stand? |
| `/spine-ready FE-1` | May this one item be built? |
| `/spine-change` | Something agreed has to behave differently (section 10) |
| `/spine-goldfish FE-1` | Does the specification make sense to a stranger? (optional) |

An illustrative answer from `/spine-ready` (Claude's wording varies):

```text
Not ready: FE-1 Book a service appointment

Lineage complete     yes   SN-1 -> BO-1 -> BN-1
Acceptance present   yes   2 scenarios
Agreed               no    SC-2 is draft
No comments waiting  yes
No open assumptions  no    "The workshop system can tell us which times are free"

Goldfish check: not run (optional, /spine-goldfish)
```

The right response to *Not ready* is to close the gaps with the analyst, not to start anyway.

### 8.3 Plan

`/spine-plan FE-1`, after the gate passes. Claude reads the code, tells you what it understood, proposes a design with at least one real alternative, and writes `docs/design/FE-1.md`.

*Why:* changing your mind costs minutes in a plan and days in code. And if a session is lost, a new one reads the plan and carries on.

The heart of the plan is the files table:

```markdown
| Action | Path                              | Why                              | Scenarios  |
|--------|-----------------------------------|----------------------------------|------------|
| create | src/Booking/BookAppointment.cs    | Reserves the time and records it | SC-1, SC-2 |
| change | src/Booking/FreeTimes.cs          | Hide times already taken         | SC-1, SC-2 |
| create | tests/Booking/BookingTests.cs     | One test per scenario            | SC-1, SC-2 |
```

Every file to be created, changed or deleted is listed, and every scenario appears against at least one file. If the build needs a file that is not listed: stop, add the row with its reason, then continue.

`/spine-goldfish FE-1 --plan docs/design/FE-1.md` asks fresh readers whether they could build it in one pass. **Only you** set the plan to approved. The plan says *how*; it never copies the specification, it cites codes.

Small fixes need no plan.

### 8.4 Build

**Pull.** `/spine-pull FE-1` writes the Gherkin into your feature folder, each scenario tagged with its code, status and revision:

```gherkin
  @SC-1 @status:agreed @rev:3f9a1c2b7d04
  Scenario: An owner books a free time
```

**Test first, then code.** Put the scenario code in the test, as a name, tag or comment:

```csharp
// SC-1
[Fact]
public void Owner_books_a_free_time() { /* ... */ }
```

**Cite codes** in commits and pull requests (`FR-1 / SC-1`).

Never edit a pulled feature file by hand. A change to behaviour starts in BAssist.

*Why the `@rev` tag:* it is a fingerprint of the scenario's text. If someone changes the scenario after your test was written, verification notices.

### 8.5 Verify

`/spine-verify FE-1`, with `--plan docs/design/FE-1.md --base main` when there is a plan.

| It does | Result |
|---|---|
| Traces every scenario to a test | **Blocks** on: not pulled, changed since the test (`@rev`), no test, unknown or duplicate or missing tags, gaps not yet filed |
| Compares the plan with what changed | Warns: unplanned files, planned files untouched, scenarios no file covers |
| Checks whether requirements moved since the plan | Warns |
| Walks an edge-case list: boundaries, empty input, duplicates, permissions, illegal state changes, concurrency, time, failing dependencies | Missing cases become gap rows |

For a second opinion, it produces a **review bundle** (`spine-verify-report/report.md`) for an independent reviewer: another model or a fresh session, read-only. Its findings are questions for the analyst, not changes to the specification.

The trace proves a test *mentions* a scenario, not that it asserts the right thing. Run the tests and read them.

### 8.6 Feed back

Covered next.

---

## 9. The feedback loop

Delivery always finds things analysis missed. The loop turns each one into a recorded decision.

```mermaid
flowchart LR
    open(["open"]) -->|reply| answered(["answered"])
    answered -->|apply| implemented(["implemented"])
    implemented -->|verify| closed(["closed"])
    implemented -.->|send back| answered
    answered -.->|follow-up question| open
```

| Step | Who | How | Thread |
|---|---|---|---|
| 1. Log | Claude or developer, while working | A row in `docs/requirements-gaps.md` | not in BAssist yet |
| 2. File | You run `/spine-feedback` | Each row becomes one comment on the record concerned | open |
| 3. Answer | A person, in BAssist | A reply with the decision | answered |
| 4. Apply | You run `/spine-apply` | Requirement first, then tests and code; report on the thread | implemented |
| 5. Verify | A person, in BAssist | Close, or reply | closed, or answered again |

### 9.1 The example, round the loop

While verifying, a case turns up that no scenario covers. The gap log gets one row:

| # | Area | Gap / question | What the app does today | Suggested default | Decision | Status | Filed |
|---|---|---|---|---|---|---|---|
| G-01 | FE-1 | May one vehicle hold two appointments on the same day? | Allows it | Refuse the second and show the first | | open | |

`/spine-feedback` shows where each row will be posted, waits for your yes, then posts:

```text
Finding: G-01 May one vehicle hold two appointments on the same day?
Observed: the app allows it
Suggested: refuse the second and show the first
Evidence: verified
```

The analyst replies: *"Refuse a second booking for the same vehicle on the same day. Different days are fine."*

`/spine-apply` shows what it will change and waits. Then:

1. Adds the business rule "One appointment per vehicle per day" and a scenario for the refusal.
2. The new scenario starts as draft. **The analyst agrees it** (and approves again any requirement whose text changed).
3. Pulls the feature file, adds the test, changes the code, runs the tests.
4. Reports on the thread:

```text
Implemented: a second booking for the same vehicle on the same day is refused.
Requirements: rule "One appointment per vehicle per day" added; SC-3 added to FE-1
Tests: Second_booking_same_day_is_refused, passing
Code: src/Booking/BookAppointment.cs
Not done: nothing
```

The analyst checks it and closes the thread.

### 9.2 Rules of the loop

- **Log in the same turn** as the fix or decision, even when it seemed obvious.
- **Do not log** plain bugs (code not matching a written requirement), test data, tooling and access, or anything about the plugin or tokens.
- Each row is posted **once**, however often the command is run.
- Claude acts only on the latest reply **written by you**. A colleague's reply is shown to you, not acted on.
- BAssist refuses "implemented" unless a record changed after the answer, or a reason is given why none needed to.
- **No tool can close a thread.**

*Why comments and not a new kind of record?* A comment is a temporary conversation. The answer belongs in the artefacts that already exist: a rule, a requirement, a scenario, an assumption. A decision that lives only in a comment is invisible to readiness, exports, tests and the next person.

---

## 10. When the business changes its mind

Run `/spine-change`, or do the same in BAssist.

Example: *"Fleet customers want to book several vehicles at once."*

1. State the change in one sentence and confirm it.
2. Find what it touches: SN-1, FE-1, its scenarios, and the tests and code that cite them.
3. Create a **change request** linked to the stakeholder need.
4. Mark affected items **need revision**. The readiness check now shows them.
5. Revise requirements and scenarios. Question the change before drafting it.
6. A person agrees the revised items.
7. Only then: pull, update tests, change code.
8. Mark replaced items **deprecated**. Do not delete them.

If nothing in the spine matches, it is not a change but new scope: start from the business need.

A typo fix, refactor or dependency update that changes no specified behaviour needs none of this.

---

## 11. Starting from existing code

For a system that runs but has no written requirements, `/spine-recover` reads the code and drafts features, scenarios, requirements and rules.

What to expect:

- Everything it writes is **draft**. Code shows *what* a system does, never *why*.
- Above the solution level it creates clearly labelled **placeholder** needs, each with an open assumption, so the build gate fails until an analyst replaces them.
- Doubtful behaviour is raised as **questions**, ranked, with a limit you set (`--sensitivity`, 0 to 100, default 30) so the analyst is not flooded.
- `--dry-run` shows what it would write without writing.

It reads Shift Framework solutions. It is a line scanner with a judgement pass, not a compiler: treat the result as a head start, not a specification. Its BAssist steps have not yet been run against a live project, so try it with `--dry-run` first.

---

## 12. Delivery guardrails

Rules in a note can be skipped. The guardrails turn three of them into checks. `/spine-guardrails` installs them at any stage.

| Guardrail | Rule |
|---|---|
| A. Coverage | Every requirement has acceptance; every scenario has an automated test |
| B. Consistency | Every change is checked against the framework's own conventions |
| C. Comments return to the spine | No fact lives only in a comment |

It installs the document (`docs/delivery-guardrails.md`), a check runner (`.spine-checks` and `scripts/`), a scenario-coverage check, a git commit hook (only with your yes), a CI template, the gap log and a pull request template.

On a project already under way, today's gaps are frozen in a **baseline**: they warn, only new gaps block, and the list can only shrink. Files you have changed are never overwritten.

The full text, including the definition of done, is in [delivery-guardrails.md](delivery-guardrails.md).

---

## 13. One feature from ask to done

| # | Who | Action | Result |
|---|---|---|---|
| 1 | Analyst | Records the brief: "The phones are always busy, customers want to book online" | Brief received |
| 2 | Analyst | Starts the project; writes BN-1, BO-1, SN-1 | The reason is on record |
| 3 | Analyst | Adds the out-of-scope item "online payment" and the assumption about free times | Limits are visible |
| 4 | Analyst, Claude | Draft FE-1, FR-1, NFR-1, scenarios, the cancellation table | Solution drafted |
| 5 | Analyst | Confirms the assumption with the workshop team, marks it validated | Gate condition 5 clear |
| 6 | Reviewer | Approves SN-1, FE-1, FR-1 and NFR-1; sets the scenarios to agreed | Agreed |
| 7 | Developer | `/spine-checkout`, then `/spine-ready FE-1` | Ready |
| 8 | Developer, Claude | `/spine-plan FE-1`; developer approves | `docs/design/FE-1.md` |
| 9 | Claude | `/spine-pull FE-1`, tests first, then code | Tests carry SC codes |
| 10 | Claude | `/spine-verify FE-1` finds the double-booking case | Gap row G-01 |
| 11 | Developer | `/spine-feedback` | Thread open on FE-1 |
| 12 | Analyst | Replies with the decision | Thread answered |
| 13 | Developer, analyst | `/spine-apply`; analyst agrees the new scenario; run again | Thread implemented |
| 14 | Claude, analyst | `/spine-verify` passes; analyst closes the thread | Done |

At the end the three questions have answers: every agreed scenario has a test; each behaviour traces to BN-1; and a change to booking rules starts at a known place.

---

## 14. Reference

### 14.1 Commands

| Command | Use it to |
|---|---|
| `/spine-init` | Connect a code project to BAssist |
| `/spine-guardrails` | Install or update delivery checks |
| `/spine-recover` | Draft a spine from existing code |
| `/spine-checkout [status]` | Write or check the local copy of the requirements |
| `/spine-status` | See readiness, gaps and waiting threads |
| `/spine-ready <code>` | Apply the build gate |
| `/spine-change` | Take a change through the spine |
| `/spine-goldfish <code> [--plan <file>]` | Test whether a spec or plan stands on its own |
| `/spine-plan <code>` | Write the technical plan |
| `/spine-pull [code]` | Bring Gherkin feature files into the project |
| `/spine-verify [code]` | Trace scenarios to tests and find gaps |
| `/spine-feedback` | Send logged gaps to BAssist as comments |
| `/spine-apply` | Do what the answered threads say |

### 14.2 MCP tools

| Read | Gives |
|---|---|
| `list-projects` | Projects you can see |
| `get-readiness` | Gaps, severity, score |
| `get-record`, `list-records`, `describe-entity` | One record; records of a kind; the fields of a kind |
| `get-lineage`, `get-traceability` | Parents and children of one record; the full matrix |
| `get-gherkin`, `get-acceptance-plan` | Feature files; every check with its status |
| `get-process-flow` | A process diagram as Mermaid text |
| `list-comments`, `get-attachment` | Threads and their state; an attached file |
| `get-checkout-status`, `get-checkout-manifest`, `get-checkout-file` | The local copy: current or not, its files, one file |

| Write (needs a write token) | Does |
|---|---|
| `create-record`, `update-record` | Create or change a record |
| `delete-record` | Delete; only when you ask for it |
| `add-comment`, `mark-comment-implemented` | Raise a finding; report an applied decision |
| `link-brief-project` | Link or start a project from a brief |

Claude acts as you: it sees only your organisation's data, does only what your role allows, and its changes show in history as "via AI assistant".

### 14.3 Files in a code project

| Path | What it is | Commit it? |
|---|---|---|
| `.need-spine.json` | Project binding | Yes |
| `docs/spine/` | Read-only copy of the requirements | Yes |
| `features/` (or your own folder) | Pulled Gherkin | Yes |
| `docs/design/<CODE>.md` | Plan for one item | Yes |
| `docs/requirements-gaps.md` | Gap log | Yes |
| `spine-goldfish-report/`, `spine-verify-report/` | Check results and review bundle | Your choice |
| `spine-recover-work/` | Scratch files of recovery | No |

---

## 15. Troubleshooting and common questions

| Symptom or question | Answer |
|---|---|
| Claude has no BAssist tools | Check `BASSIST_URL` and `BASSIST_TOKEN`, that BAssist is running, then restart Claude |
| A write is refused | The token is read only. Create one with write access. Do not fall back to files |
| The working rules do not appear at session start | The project needs `.need-spine.json`, Node.js, and a new session |
| The checkout says a file was edited by hand | Raise the difference as a comment if it matters, then let the checkout overwrite it |
| An approved item went back to draft | Its content was edited. Approve it again |
| A feature cannot be agreed | It has no scenario; add one |
| Do I need all five levels for a bug fix? | Not if no specified behaviour changes |
| The requirement is silent and I am blocked | Log the gap. Carry on with the suggested default if that is safe; otherwise stop on that item |
| Do we need a decision table for every rule? | No. Only for rules with several conditions |
| Is a goldfish check required? | Never. It is information |

---

## 16. What the method does not do

- It cannot tell whether the business need is right. People own that judgement.
- A traced scenario is not a good test. Review the tests.
- Fresh readers can share your blind spots, and can raise gaps that are not real.
- Edge-case completeness cannot be proven.
- It depends on habit. The tools make the path visible and easy; the team has to start from needs.

---

## Related documents

- [Workflow map](need-spine-process-v2.pdf)
- [MCP endpoint](mcp.md)
- [Delivery guardrails](delivery-guardrails.md)
- [Design layer](design-layer.md)
- [Plugin README](../plugin/need-spine/README.md)
