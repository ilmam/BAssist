# Sequence diagrams — design

Date: 2026-12-06. Status: approved in conversation; amended while planning (own Design leaf, Architecture moves to Design, deprecated skipped) (user: "ok let's go with your suggestions").

## Intent and why

BAssist captures what the business needs and how a process flows (process flows, state flows), but not the exact order of calls between systems or actors ("the dealer app asks the gateway to hold funds, the gateway answers, then…"). An AI building a feature needs that order, with who calls whom and what comes back. A sequence diagram gives it, in a form BAssist can check and the spine checkout can hand over as Mermaid.

## Goals

- A new record, **Sequence Diagram**, with participants and an ordered list of messages, optionally grouped (alt / opt / loop).
- Mermaid `sequenceDiagram` text is **generated** from the data, never typed.
- Reachable by UI, MCP and the spine checkout, like the other design records.

## Non-goals

- Participants linked to Stakeholder or Architecture records (free text for now).
- Nested groups, activation bars, `par`/`critical`/`break`, autonumber.
- Checking a sequence against process flows or generating tests from it.
- A paste-Mermaid import (a possible later step).

## Anti-goals

- A diagram that can be saved in a state that renders broken. A message must name existing participants; unknown names are refused.

## Approaches considered

- **A. Structured record, Mermaid generated (chosen).** Same shape as State Flow: JSON data, a generator class. Checkable, form-editable, safe for an AI to edit through MCP.
- B. A text field holding raw Mermaid. Fast, but unchecked and an edit can break the whole diagram silently.
- C. A plus a paste-Mermaid import. Second parser to maintain; deferred.

## Design

Follows the State Flow pattern (`StateFlow` model, `StateDiagramMermaidGenerator`, status via `status_id`/`HasEntityStatus`).

### Record `SequenceDiagram`

| Field | Meaning |
|---|---|
| `project_id` | the project (tenant scoped like other records) |
| `title` | name, required |
| `description` | what the sequence shows, optional |
| `feature_id` | optional link to one Feature; not unique (a feature may have several diagrams) |
| `participants` | JSON, ordered list of names (strings), at least 2, none blank, none repeated (case-insensitive) |
| `messages` | JSON, ordered list of items, see below, at least 1 |
| `status_id` | like State Flow |

A **message item** is `{from, to, text, kind, note}`:
- `from`, `to`: each must equal one of `participants` (case-insensitive match, stored with the participant's spelling). `from` may equal `to` (a self call).
- `text`: required, one line.
- `kind`: `call` (default, `->>`), `reply` (`-->>`), `async` (`-)`).
- `note`: optional text, drawn as a note over the receiver.

Groups (alt / opt / loop; one level, no nesting): the message list may also contain **group markers**: `{group: {type, label}}` opens a group, `{else: label}` starts the second `alt` branch, `{end: true}` closes it. Markers and messages share one ordered list, so the order is the order drawn. The normaliser refuses an `else` outside an `alt`, an unclosed group, a nested group, an empty group.

### Normaliser (`SequenceDiagramNormalizer`)

Like `DecisionTableNormalizer`: lenient on shape (trims text, drops blank items, defaults `kind`), strict where the diagram would break (unknown participant, bad group structure). Strict rules live in the DTO `rules()` / `after()`; the model `saving` hook only normalises.

### Mermaid generator (`SequenceMermaidGenerator`)

`generate(title, participants, messages): string`. Declares every participant first (`participant P1 as Name`, with ids `P1..Pn` so names with spaces or non-ASCII are safe), then messages in order, groups as `alt label` / `else label` / `end`. Text and labels have `;`, `#` and newlines made safe. Deterministic: same data, same text.

### Surfaces

- **UI:** a leaf of the **Design** folder, next to Screen, Journey and Data Dictionary, page-based form (not modal) with a participants list and a messages grid (from / to selects filled from the participants, kind, text, note, and group-marker rows), plus a live-rendered Mermaid view on the show page like State Flow.
- **MCP:** works through the generic record tools. `describe-entity` explains `participants` and `messages` (special case like `DecisionTable`); `get-record` also returns `mermaid`.
- **Export pack:** key `sequence_diagrams` (sorted by title), with the feature relation loaded.
- **Spine checkout:** `design/sequences.md` (one record per diagram: `#<id> <title>`, `feature: FE-n`, `description`, then a fenced Mermaid block); listed in `index.md`; its model joins `tracked()` and `PACK_ENTITIES` (`'sequence_diagrams' => 'SequenceDiagram'`); a deprecated diagram (status Deprecated) is left out of the checkout, like retired glossary terms. (`retired.md` lists only records that have a code, which a diagram does not.) The feature's own file says nothing about it (the diagram file links to the feature).
- **Plugin:** the need-spine skill and reminder mention `design/sequences.md`; version 0.9.0, README entry.
- **Readiness:** no new check.

## Left to the builder

Exact form layout and JS, Mermaid escaping details, icon, English labels, the permission-copy migration (copy from `StateFlow`, as the glossary migration copied from `BusinessRule`).

## Where it sits: analysis versus design

Agreed rule (the technology test): if the business can confirm it without knowing how the solution is built, it is **analysis** (needs, rules, glossary, process flows, state flows, requirements, acceptance); if it only makes sense once a solution is chosen, it is **design** (screens, journeys, architecture, calls between systems, data dictionary). So:
- Sequence diagrams are design: they give the order of calls between systems.
- **Architecture (C4) moves from the Diagrams hub to the Design folder** as its own leaf (like Strategic Baseline's), because it records a design decision.
- State Flow and Swimlane Flow stay in analysis; the Diagrams hub keeps only those two. A state flow written in technical states ("Retrying", "Cache stale") is a sign it belongs in design.
- Design folder purpose text becomes: how the solution is realized: UI designs, architecture, calls between systems and the data dictionary.

## Constraints

- Commit `database/database.sqlite` before the first migration (standing rule).
- Update the process diagram only if a skill, phase or tool changes (none does).
