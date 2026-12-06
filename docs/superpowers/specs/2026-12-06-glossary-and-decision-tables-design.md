# Glossary and decision tables: design

Status: draft for approval, 2026-12-06. Not built.

## Intent

BAssist captures requirements as prose. Two kinds of prose are where an AI (or a developer) most easily goes wrong:

- **Vocabulary.** One concept gets several names. In the Used Cars Auction project the same thing is a patch, a batch, a session and an "auction sitting". An AI that reads all four may build four things.
- **Dense conditional rules.** About 7 of the 73 rules of that project (for example #15 bid rules, #35 approval of winning bids, #14 after-bidding actions) are chains of conditions and exceptions in one paragraph. A table of conditions and outcomes is exact, shows missing cases, and each row is one test.

This design adds a **Glossary** and **Decision tables** to BAssist, and carries both into the spine checkout so an AI reads them first.

Found while checking BABOK v3 (10.23 Glossary, 10.17 Decision Modelling, 10.9 Business Rules Analysis) against the code: BAssist has no vocabulary record and no structured form for a rule. The evidence is from one project; nothing here has been tested against build accuracy (see Pilot).

## Goals, non-goals, anti-goals

Goals
- One agreed name per concept, with the names to avoid, readable by people and AI.
- A rule that is a decision can be written as a table whose rows are exact and testable.
- Both show up in the checkout (`glossary.md`, `decision-tables.md`) and in the MCP read tools.

Non-goals (first version)
- Linking tables or terms to features (a separate item: rules, constraints, assumptions and risks have no links to what they govern).
- Detecting overlapping or missing rows in a table automatically.
- Generating Gherkin from a table.
- Scanning records for undefined or misused terms.

Anti-goals
- Do not make either mandatory. A project with no glossary and rules in prose keeps working and its readiness does not go down.
- Do not add a second place where a rule's meaning can differ from its text: a table makes a rule exact, it does not replace the rule.

## Where they fit

The folder menu follows BABOK knowledge areas in BA-journey order (`config/navigation.php`, `project_folders`).

| What | Folder | Position | Why |
|---|---|---|---|
| Glossary | Requirements Modeling | after Stakeholder, before Stakeholder Need | vocabulary follows the actors and comes before needs and rules |
| Decision tables | Requirements Modeling, inside the **Rules & Assumptions** hub | a new section on the hub beside Assumption, Constraint, Business Rule | a decision table is a precise form of a business rule |

## Approaches considered (decision tables)

- **A. A separate record in the Rules hub.** Own status, own comment threads, own change history, optional link to the rule it makes exact. Chosen.
- **B. A field inside Business Rule.** Less work, no new menu item. But at most one table per rule, no status or comments of its own, and harder to link later.

The user's assumption is one rule = one table, and chose A on the grounds that a separate record is cleaner. The link is therefore a **nullable `business_rule_id`**, not unique: usually one table per rule, but a rule that needs two (for example #15) is not blocked.

Glossary has no real alternative: a simple project-level list of terms.

## The records

### Glossary term (`GlossaryTerm`)

| Field | Notes |
|---|---|
| `project_id` | required |
| `term` | the agreed name; unique within a project (case-insensitive) |
| `definition` | one or two sentences |
| `aliases` | other names people use for it ("also called") |
| `avoid` | names not to use, and why if useful |
| `status` | `draft`, `active` or `retired`, the same lifecycle as business rules (`BusinessRuleStatus`) |

### Decision table (`DecisionTable`)

| Field | Notes |
|---|---|
| `project_id` | required |
| `title`, `description` | what decision this makes |
| `business_rule_id` | optional, the rule it makes exact |
| `hit_policy` | `unique` (exactly one row matches), `first` (the first matching row wins), `any` (several may match but must agree). Default `unique` |
| `conditions` | JSON, ordered list of labels (the input columns) |
| `outcomes` | JSON, ordered list of labels (the result columns) |
| `rows` | JSON, ordered list of `{when: [cell per condition], then: [cell per outcome], note}`; cells are positional (index i belongs to label i) |
| `status` | `draft`, `active` or `retired`, as for rules |

A cell is plain text. `-` means "any value". Validation is in the DTO rules (at least one condition, one outcome and one row; condition and outcome labels not blank and not repeated; hit policy one of the three). A normaliser (like `DataDictionaryNormalizer`, which is lenient) drops blank rows and pads a missing cell with an empty string, so stored data always has the same shape. Neither judges the business meaning.

## What changes in BAssist

1. **Scaffolding.** Both are entities under the existing convention layer (`config/crud.php`, `make:entity`). Glossary term: the simple hybrid profile. Decision table: a material profile with a controller and a form with a row grid, following `DataDictionary` (its JSON column, normaliser and form).
2. **Navigation.** `config/navigation.php`: a Glossary leaf in Requirements Modeling; `DecisionTable` added to the Rules & Assumptions hub's `entities` and tabs.
3. **Permissions.** Both appear in the role permissions list like every entity; nothing is granted by default except to roles that already see all records.
4. **Export pack and MCP.** `ProjectExportService` adds `glossary` and `decision_tables`. `describe-entity`, `list-records`, `get-record`, `create-record` and `update-record` work for both through the generic entity path; `get-record` on a decision table returns the table as Markdown as well as JSON.
5. **Spine checkout.**
   - New `glossary.md` (term, definition, aliases, avoid), listed in `index.md`, and `decision-tables.md` (each table as a Markdown table with its hit policy and the rule it belongs to).
   - Deterministic like every other file. Status is shown on each record. **Retired records are not exported to the checkout** (deleted ones never are); they stay in BAssist and in the export pack. Retiring a record still moves the change token. A retired name is carried by the `avoid` field of the term that replaced it. Business rules keep their current behaviour (retired ones are still listed in `guardrails.md`); changing that is a separate decision.
   - The change token's tracked-tables list gains both tables, so the fast freshness check sees a new term. A test pins this.
   - Both respect `EntityAccess` view permission like the existing sections.
6. **Plugin.** The need-spine skill's "Reading the requirements" section and the session reminder say: use the glossary's terms exactly, read `decision-tables.md` when working on a rule that has a table. The process diagram is updated if a skill's wording changes in a way the diagram shows.
7. **Readiness.** One informational check, `glossary_captured` (like `rules_captured`), and nothing blocking. Quality checks are a separate item.
8. **Migrations.** Two new tables. `database/database.sqlite` is committed before the migrations run (standing rule for this repository).

## Tests (shape of the plan, not the plan)

- Normaliser: rejects a row missing a cell, a duplicate key, no rows.
- Glossary: term unique within a project; same term allowed in another project.
- Decision table: save, edit, link to a rule, delete the rule keeps the table (link set null).
- Checkout: files appear only when records exist; deterministic; changing a cell changes only `decision-tables.md`; adding a term moves the change token; a user without view permission gets no `glossary.md`.
- MCP: `describe-entity` and `get-record` for both.

## Pilot (before wider use)

Write the table for rule #15 and rule #35 of the Used Cars Auction project, and the glossary for its patch/batch/session/sitting terms. Compare, on one feature, what an AI builds from the prose against what it builds from the table and glossary. If it finds nothing the prose did not, keep the records (they are cheap) but stop promoting them.

## My calls (not yet agreed with the user)

- `unique`, `first` and `any` only; BABOK has more hit policies and none are needed yet.
- Cell values are text, not typed or validated; `-` means any.
- Glossary term and decision table have no human-readable code in the first version (like rules, they appear as `#id`).
- Own file `decision-tables.md` instead of putting tables inside `guardrails.md`, because tables are wide and `guardrails.md` is already the largest file.
- No automatic overlap or completeness check yet.

## Left to the builder

- Exact field names and column types in the migration.
- Form layout of the row grid and its validation messages.
- Whether `glossary.md` is split when it grows large.
