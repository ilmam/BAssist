# Spine checkout: the project's requirements as AI-readable files

Status: draft for approval. Date: 2026-12-06.

## Intent and why

Claude working in a code project learns the requirements today by calling the BAssist MCP tools one record at a time (`get-readiness`, `get-lineage`, `get-gherkin`, `get-record`...). For a project whose requirements are stable, that is many round trips to rebuild a picture that has not changed.

A **checkout** writes the project's spine into the code repository as a small set of Markdown files, each for one purpose. The need-spine skills read those files first. The files are for the AI, not for people: lean, consistent, easy to grep and to read one section at a time. The PDF pack stays as it is for people.

BAssist remains the source of truth. The checkout is a derived copy, like a git checkout: you refresh it, you never edit it.

## Goals

- Claude can work on one feature (for example FE-4) by reading `index.md` and a few named files, with no BAssist call except one freshness check.
- A checkout is cheap to repeat: only files whose content changed are rewritten, so a git diff shows exactly which requirements moved.
- The checkout says when it was taken and can be compared with live BAssist to tell **current** from **stale**.
- Everything the PDF pack carries that matters for building is in the files (see Content).

## Non-goals

- Not a human document, no print layout, no cover page, no sign-off blocks.
- Not a way to edit requirements. Changes start in BAssist (existing rule), then a new checkout.
- Not a replacement for the MCP tools. Writes, comments and the live build gate stay on MCP.
- No download button in BAssist for now.

## Anti-goals (a failure even if it technically works)

- Claude trusts a stale file without knowing it.
- Someone edits a checked-out file by hand and it becomes a second source of truth.
- The files cost more tokens to read than the MCP calls they replace.

## Constraints

- BAssist is a web app and cannot write into the code repository. The file writing is done by a skill in the repo session; BAssist only returns content.
- MCP clients limit the size of one tool result, so no single call may return the whole pack. The design fetches one file per call.
- The session-start hook is a Node script with no MCP access. It can report the age of the checkout but cannot compare it with live BAssist.
- Record codes exist only for records with a number: BN, BO, SN, FE, FR, NFR, Risk, Change Request (shown `BO-1`, not zero-padded). Assumptions, constraints, business rules, scope items and screens are referred to by id and title (screens also by their pack number).

## Approaches considered

1. **One timestamped file** (`pack-<timestamp>.md`). Simple, mirrors the PDF. Rejected: every read loads everything, old files pile up, and a large project can exceed the MCP result limit.
2. **A new snapshot folder per checkout.** Keeps every version on disk. Rejected: most files repeat, and a "latest" pointer is needed.
3. **One flat folder, updated in place, one file per purpose, a manifest with the timestamp and a hash per file.** Chosen. Git holds the history; the hashes drive both incremental refresh and the staleness check.

The user chose decomposition into several purpose-specific Markdown files, flat, and left the location to me.

## Design

### Layout (default `docs/spine/`, configurable as `spine_dir` in `.need-spine.json`)

```
docs/spine/
  MANIFEST.json            checked_out_at, project, bassist version, files[{path, hash}]
  index.md                 read first: how to read the pack, one line per record, readiness snapshot
  need-chain.md            brief and strategy, then BN -> BO -> SN with links by code, stakeholders and RACI
  guardrails.md            business rules, constraints, assumptions, risks, scope in/out
  features/FE-4.md ...     one self-contained file per live feature (see below)
  requirements.md          FR and NFR that no feature file already carries (a project may have no features)
  design/screens.md        screens as Salt, with journeys
  design/flows.md          swimlane and state flows as Mermaid, steps with requirement codes
  design/data-dictionary.md  entities and fields
  design/architecture.md   the C4 views as Mermaid
  open-items.md            open comment threads and open assumptions (the volatile file)
  retired.md               deprecated records, marked "do not build from these"
```

**A feature file is everything needed to build that feature, in one read:** its fields and status; the chain above it as one line each (SN, BO, BN with their codes and titles); the FRs and NFRs of its stakeholder need with their acceptance criteria; its Gherkin exactly as returned; the screens linked to those requirements and the process steps the feature and its requirements link to, as codes with the file and heading where each lives; and one line pointing to `guardrails.md`. Screens and flows are referenced, not copied, because Salt can be long. Business rules, constraints, assumptions and risks are project-wide in BAssist (none links to a feature, and a risk has only a free-text `related_to`), so they are not copied into feature files: the session rules tell Claude to read `guardrails.md` once per session, and the feature file's last line reminds it.

If any file would pass roughly 600 lines on a large project, the builder may split it by record the same way; `index.md` and the manifest say where each record is.

### How the layout serves the AI (the design rules)

1. **Organised by task, not by table.** The common task is "build or change FE-x", so that is one file. The same facts appear in each feature file that needs them. Duplication costs a few tokens and saves a round of file reads; the files are derived, so there is nothing to keep in sync by hand.
2. **`index.md` is a router.** It opens with a short "to build a feature read X; to check lineage read Y; for UI read Z" section, then one line per record (code, title, status, file). Claude reads it first and nothing else until it knows what it needs.
3. **Volatile data lives in one file.** Open comments and open assumptions change daily and only matter at the gate, so they are in `open-items.md` alone. The other files stay byte-stable and rarely show in diffs.
4. **Terse and predictable.** Fixed field order per record type, `key: value` lines, codes for every link, no prose that restates a field, no labels repeated per row. Greppable: `grep FR-12 docs/spine` finds every place a record is mentioned.
5. **Each file says what it covers.** Its header lists the record codes inside it, so Claude can decide from a few lines whether to read on.
6. **Retired stays out of the way.** Deprecated records exist only in `retired.md`, so they cannot be mistaken for live ones.

### File format

- Each file begins with one line: generated by `/spine-checkout`, read-only, change in BAssist and check out again.
- Content is deterministic: the same data renders to identical bytes. **No timestamps inside content files**, so unchanged records produce unchanged files. The time lives only in `MANIFEST.json` (the one file that changes on every checkout); `index.md` has none, so it only changes when records do.
- Records are `## CODE Title` sections with `key: value` lines in a fixed order per type. Every link to another record is its code (or id and title where no code exists). Gherkin and Salt are copied exactly as BAssist returns them.
- No traceability-matrix file: the links already carry it.
- Deprecated records appear only in `retired.md`, never in the other files. Statuses are shown, because "agreed" matters to readiness.

### Content source

A new renderer, `SpineCheckoutService`, built on `ProjectExportService::build()` and `GherkinFeatureAssembler`, so the PDF and the checkout cannot disagree about what the project contains. It produces a list of `{path, content, hash}`. Open comments come from `CommentService`. It does not reuse the Blade views.

### Freshness: a fast check and an exact check

The user's idea: compare the checkout's time with the latest change in the database. Built as a **change token** instead of a bare timestamp, because times alone miss a removed link or a history-less bulk import. `get-checkout-status` returns `change_token` (a hash of per-table row counts and the latest created/updated/deleted times of everything the checkout reads, link tables included), plus `server_time` and `latest_change_at` for information. `MANIFEST.json` stores the token taken at checkout; if the live token equals it, the checkout is current after one cheap call and nothing is rendered. `checked_out_at` is the server's time at checkout, never the local clock. A different token only means "possibly stale", because a new comment moves it without touching the spec, so the **exact check** (the manifest's per-file hashes) decides which files really differ. Known limit: a second edit of one record in the same second after the token was read is not seen by the fast check; the exact check sees it.

### MCP tools (read-only)

`get-checkout-status` (fast check), then the two below.

- `get-checkout-manifest(project_id)`: renders everything in memory and returns `[{path, hash}]` plus the BAssist time and counts. This is the freshness check and the checkout plan.
- `get-checkout-file(project_id, path)`: returns the content of one file.

Both follow the existing pattern (`BAssistTool`, `respond`, registered in `BAssistServer`, documented in `docs/mcp.md`, tested in `tests/Feature/McpServerTest.php`). Access rules are the same as `get-gherkin`.

### Skill: `/spine-checkout` (in the need-spine plugin)

1. Read `.need-spine.json` for the project and `spine_dir` (default `docs/spine/`).
2. Call `get-checkout-manifest`. Compare each hash with the local `MANIFEST.json` and with the hash of the file on disk.
3. If a local file differs from its recorded hash, it was edited by hand: stop and ask (same rule as `spine-pull`).
4. Fetch only the changed or missing files with `get-checkout-file`; delete files that no longer exist; write the new `MANIFEST.json` and `index.md`.
5. Report which files changed, in one short list.

`/spine-checkout status` does steps 1 to 2 only and says current or stale, and which files.

### Where it fits in the Need Spine process (the six-phase diagram)

The checkout makes work faster (reads from files) and the capture of requirements more accurate (the code is always tied to a known version of the spec):

- **1 Set up:** `/spine-init` records `spine_dir`; the first `/spine-checkout` creates the files.
- **2 Check:** `/spine-ready` reads lineage and acceptance from the files and checks live only what changes daily (comments, assumptions). It refreshes a stale checkout first, so the gate never judges an old spec.
- **3 Plan:** `/spine-plan` records the spec version it planned against (`Spec: features/FE-4.md@<hash>`); `/spine-goldfish` gives its fresh readers the same feature file the builder reads.
- **5 Verify:** `/spine-verify` warns when the spec has moved since the plan was written.
- **6 Feed back:** `/spine-apply` ends with a refresh, so the files match the decisions just applied, and the git diff of `docs/spine/` shows what changed.
- Unchanged and live by nature: `/spine-status`, `/spine-pull`, `/spine-change`, `/spine-feedback`.

### Reading side

- The session-start hook adds one line when a checkout exists: where it is, when it was taken, and its age. It cannot say stale (no MCP), so it tells Claude to run the status check before relying on it for a build decision or when the checkout is more than a few days old.
- The method rules in `hooks/reminder.md` and the skills (`need-spine`, `spine-ready`, `spine-plan`, `spine-goldfish`, `spine-verify`, `spine-recover`) prefer the checkout for lineage, requirements and Gherkin, and keep using MCP for what must be live: open comment counts, thread status, assumption status at the gate, and every write.
- Without a checkout, nothing changes: the skills work as they do now.

## Left to the builder

- Exact field order and wording per record type, and the Markdown for Mermaid, Salt and journeys.
- A quick token check on a real project: reading `index.md` plus one feature file should be clearly smaller than the MCP calls it replaces. If it is not, trim the feature file before anything else.
- The hash (any stable content hash) and the manifest's JSON shape.
- Whether `open-items.md` is rendered from `CommentService` directly or from `ProjectInsightsService`.
- Test coverage: renderer determinism (same data, same bytes), deprecated records only in `retired.md`, incremental refresh, the hand-edit refusal, and the two MCP tools.
- Splitting an oversized file by record.

## My calls (not yet agreed with the user)

- Location `docs/spine/`, beside the feature files and delivery docs, committed with the code.
- Layout follows the user's own sketch (need-chain, guardrails, features/, open-items, retired), plus a `design/` folder so a reader of one screen does not load the whole design, and a `requirements.md` for requirements not attached to a feature. The user said either structure was acceptable and that helping the AI is what matters most.
- Feature files are self-contained and duplicate the requirement text they need (guardrails are project-wide and live only in `guardrails.md`); screens and flows are referenced by file and heading, not copied.
- No timestamps inside content files, so diffs stay quiet.
- Two small MCP tools (manifest, file) instead of one big tool.
- `open-items.md` changes often, so it will show in most diffs. That is expected; the build gate still checks comments live over MCP.
- The hook reports age only; the real stale check is the MCP manifest call.
- Skill name `/spine-checkout`, matching the user's "requirements checkout".

## Measured

Measured on the real Used Cars Auction project (25 features, 32 checkout files, 387 KB in all). `index.md` is 15 KB, `guardrails.md` 38 KB (read once per session), `need-chain.md` 13 KB, `design/screens.md` 40 KB, `open-items.md` 81 KB (a hint only, never read casually). A feature file averages 7.5 KB (2 to 15 KB). The live route for the same feature, `get-lineage` plus `get-gherkin` only, averages 7.9 KB of JSON, and leaves out the requirement statements, the governing rules and `get-record`, which the feature file already contains. So the byte count per feature is about equal; the saving is in calls (one file read against at least three tool calls, plus a query per rule or constraint) and in having the requirement text, lineage and Gherkin together and deterministic. The criterion "clearly smaller" is therefore met for calls, not for bytes. Cost to watch: `guardrails.md` on this project is large; if it becomes a burden, split it by kind.
