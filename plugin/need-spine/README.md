# Need Spine

Develop software with the Need Spine method: every piece of code traces back through five levels of lineage (business need, objective, stakeholder need, solution, acceptance) to the reason it exists. BAssist holds that lineage; this plugin teaches Claude to work from it.

## What is included

| Part | What it does |
|---|---|
| **need-spine** skill | The method. Claude builds the lineage with you, applies a hard gate before writing code, and starts every change on the spine |
| **/spine-init** | Once per code project: writes `.need-spine.json`, which says which BAssist project the code implements |
| **/spine-status** | Readiness of a project: gaps by severity, comment threads by who has to act, and the next step |
| **/spine-ready** | Checks whether one feature or requirement may be built |
| **/spine-pull** | Brings the Gherkin feature files from BAssist into the code project |
| **/spine-checkout** | Writes the project's requirements as a small set of read-only Markdown files in `docs/spine/` (an index, one file per purpose, one self-contained file per feature), so Claude reads them instead of querying BAssist record by record. `/spine-checkout status` says whether they are still current. BAssist stays the source of truth; comments and every change still go through BAssist |
| **/spine-plan** | After `/spine-ready`, before code: writes `docs/design/<CODE>.md` in the code project (problem, technical plan, alternatives considered, and a table of every file to create, change or delete with the scenarios each serves). `/spine-verify` then compares the table with what changed |
| **/spine-change** | Takes a requested change through BAssist before tests and code |
| **/spine-goldfish** | Optional. Gives only the exported spec of one feature to fresh reader agents with no memory of the conversation; what they had to guess goes to the gap log. Shown as an information line in `/spine-ready`, never a gate |
| **/spine-feedback** | Files the findings logged in `docs/requirements-gaps.md` as comments on the records they concern, each exactly once |
| **/spine-apply** | Does what your answers on those comments say (requirements, then tests and code), reports on each thread and marks it implemented |
| **/spine-guardrails** | Installs or updates the delivery guardrails (checks, commit hook, CI template, gap log, document) at any stage, including a project already under way: existing gaps are frozen in a baseline so only new ones block. Files you changed are never overwritten. Templates and tests are in `templates/guardrails/` |
| **Session reminder** | In a bound project, puts the working rules and the binding into every session automatically |
| **BAssist connector** | Lets Claude read and update BAssist as you |

## Setup

### 1. The connector

The connector needs two environment variables on your computer:

| Variable | Value |
|---|---|
| `BASSIST_URL` | Where BAssist runs, without a trailing slash, for example `http://localhost:8000` or `https://bassist.yourcompany.com` |
| `BASSIST_TOKEN` | A personal API token from BAssist: your name → API tokens. Read only is enough to review; allow write access to let Claude create and change records |

On Windows, in PowerShell:

```
setx BASSIST_URL "http://localhost:8000"
setx BASSIST_TOKEN "your-token"
```

Then restart Claude. Treat the token like a password; revoke it from the same page if it leaks.

BAssist itself needs the MCP endpoint installed (`composer require laravel/mcp`, then `php artisan migrate`). See `docs/mcp.md` in the BAssist repository.

### 2. Each code project, once

Open the code project in Claude and run `/spine-init`. It asks which BAssist project the code implements and writes `.need-spine.json`:

```json
{
  "bassist_project": "Used Cars Auction",
  "bassist_project_id": 6,
  "features_dir": "tests/Features",
  "test_command": "dotnet test",
  "gap_log": "docs/requirements-gaps.md",
  "spine_dir": "docs/spine"
}
```

Commit this file with the code. It holds no secrets. Start a new session afterwards.

## No rules to copy into CLAUDE.md

The method lives in this plugin, so it is the same in every project and is updated in one place. A project needs only the binding file above. From then on, each session in that project starts with the working rules already in context: requirements first, log gaps as you work, never close threads or approve records.

That reminder is a small script run at session start (`hooks/session-start.cjs`). It needs Node.js on the computer, and it prints nothing in projects that have no `.need-spine.json`. If Node.js is not installed the commands still work; only the automatic reminder is missing, and the need-spine skill still loads whenever you plan, build or change something.

Keep `CLAUDE.md` for what is particular to one codebase, which the plugin cannot know:

```markdown
# <Project name>

## Platform
- <framework and version; solution layout; where controllers, services, entities and tests go>
- <naming conventions; patterns to follow; a file to copy as the model for new work>

## Commands
- Build: <command>
- Run: <command>

## Do not
- <generated folders or files never to edit; packages not to add; anything else off limits>
```

No method rules, no gap-logging instructions, no BAssist details: those come from the plugin and the binding.

## The feedback loop

| Step | Who | What happens | Thread status |
|---|---|---|---|
| Log | Claude, while working | A row in the gap log when the requirements are silent, unclear or wrong | (not in BAssist yet) |
| File | You run `/spine-feedback` | Each row becomes a comment on the record it concerns, once | open |
| Answer | You, in BAssist | Reply on the thread with the decision | answered |
| Apply | You run `/spine-apply` | Claude updates the requirements, then tests and code, and reports on the thread | implemented |
| Verify | You, in BAssist | Close the thread, or reply to send it back | closed, or answered again |

Claude only acts on answers you wrote yourself (the user whose token it uses). A reply from a colleague is shown to you, not acted on. Claude cannot close a thread.

## Using it

- "Show the spine status of the Used Cars Auction project."
- "/spine-ready FE-004"
- "/spine-pull FE-004", then "implement it, tests first."
- "The dealer now also needs to export bids." (Claude runs the change through the spine.)
- "/spine-feedback", answer in BAssist, then "/spine-apply".

Without the connector the method still works: Claude keeps the spine as files in a `spine/` folder of the project.

## Notes

- Claude acts as you. It can only see your organisation's data and do what your BAssist role allows, and its changes appear in each record's history as "via AI assistant".
- Approving requirements and closing comment threads stay human actions in BAssist. Closing needs the approve permission.
- Findings are comments, not a new kind of record: the answer goes into the existing artefacts.
- After installing or updating the plugin, or changing the connection, start a new session.

## Versions

- **0.9.0** The checkout gains `design/sequences.md` (the order of calls between systems, as Mermaid), and the need-spine skill and the session reminder tell the reader to follow it. Needs the BAssist version that ships Sequence Diagrams.
- **0.8.0** The checkout gains `glossary.md` (agreed terms, other names, names to avoid) and `decision-tables.md` (rules made exact as tables); the need-spine skill and the session reminder tell the reader to use the terms exactly and implement every table row. Needs the BAssist version that ships the Glossary and Decision Tables records.
- **0.7.0** `/spine-checkout` (a read-only Markdown snapshot of the requirements in `docs/spine/`, refreshed only where it changed), three BAssist read tools behind it (`get-checkout-status`, `get-checkout-manifest`, `get-checkout-file`), the session hook reporting the checkout's age, the skills reading the checkout before querying, `/spine-plan` recording the spec version it was written against and `/spine-verify` warning when it moved. Needs the BAssist version that ships the three tools.
- **0.6.0** `/spine-plan` (a plan file listing every file to touch), `/spine-goldfish --plan` (fresh readers check a plan), and `/spine-verify --plan --base` (warns on files changed outside the plan). Tests for the plan check are in `skills/spine-verify/tests/`.
- **0.5.0** `/spine-goldfish` (spec-only check by fresh readers), "How to ask" interview stance in the need-spine skill, a Goldfish status line in `/spine-ready`.
- **0.3.0** `/spine-apply`, `/spine-init`, the session reminder, thread statuses (needs the BAssist migration `add_status_to_comments`).
- **0.2.x** `/spine-feedback`: findings as comments.
- **0.1.0** The method, status, ready, pull, change.
