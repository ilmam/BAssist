# Sequence Diagrams Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A `SequenceDiagram` record (participants, messages, optional alt/opt/loop groups, optional feature link) with generated Mermaid, reachable by UI, MCP and the spine checkout.

**Architecture:** Same pattern as `StateFlow`: structured JSON on a tracked record, a normaliser plus strict validation in the DTO, a `SequenceMermaidGenerator` that produces `sequenceDiagram` text, a leaf in the Design folder (Architecture moves there too), an export-pack section and a checkout file `design/sequences.md`.

**Tech Stack:** Laravel, Spatie Laravel Data, SQLite, PHPUnit, Mermaid (text only; the show page renders it like State Flow does).

**Spec:** `docs/superpowers/specs/2026-12-06-sequence-diagrams-design.md`. Pattern to copy: `StateFlow` (model, `StateFlowData`, `StateFlowRepository`, `resources/views/pages/state_flows`, `StateDiagramMermaidGenerator`) and, for the page-based form and JSON normalisation, `DecisionTable` (`app/Models/DecisionTable.php`, `DecisionTableController`, `DecisionTableNormalizer`, `resources/views/pages/decision_tables`).

## Global Constraints

- Commit `database/database.sqlite` before the first `php artisan migrate` on the real database (standing rule). Do not commit anything else unless the user asks.
- Scaffold with `php artisan make:entity SequenceDiagram --profile=virtual`, then `php artisan entity:eject SequenceDiagram --full` (`--profile=material` fails here).
- A new migration copies `role_entity_permissions` from the `StateFlow` entity to `SequenceDiagram` (as `2026_12_06_194755_create_decision_tables_table.php` does from `BusinessRule`).
- Status uses `status_id` with `HasEntityStatus` and `EntityStatus` (as `StateFlow`); deprecated = `EntityStatus::DEPRECATED`.
- Participant ids in Mermaid are `P1..Pn` with `participant P1 as <name>`; message kinds map `call` → `->>`, `reply` → `-->>`, `async` → `-)`.
- Tests use `RefreshDatabase`; checkout/MCP tests reuse `tests/Concerns/SeedsSpineProject.php` and the helpers in `SpineCheckoutTest` / `McpServerTest`.
- Menu change: the Design folder gains Architecture and Sequence Diagrams; the Diagrams hub keeps State Flow and Swimlane Flow only.
- Process diagram `docs/need-spine-process-v2.*` is unchanged (no skill, phase or tool is added or removed).

## Review Focus

- A message naming a participant that does not exist is refused (never saved broken); a participant renamed in the editor must not leave messages pointing at the old name.
- Participant names with spaces, quotes, `;`, `#` or Arabic text still produce valid Mermaid (ids are `P1..Pn`; text is made single-line and safe).
- A group left open, an `else` outside an `alt`, a nested group or an empty group is refused.
- A diagram with a deleted or foreign-project feature link survives (link is nullable, nulled on feature delete).
- A user without view permission on `SequenceDiagram` gets no `design/sequences.md`; a deprecated diagram is not exported; deprecating still moves the change token.

## File Structure

- `app/Services/SequenceDiagramNormalizer.php`: `normalize()`, `problems()`.
- `app/Services/SequenceMermaidGenerator.php`: `generate()`.
- `app/Models/SequenceDiagram.php`, migration, `app/Data/SequenceDiagramData.php`, `SequenceDiagramViewData.php`, `app/Repositories/SequenceDiagramRepository.php`, `app/Http/Controllers/SequenceDiagramController.php`, views under `resources/views/pages/sequence_diagrams/`.
- `app/Services/SpineCheckout/SequencesRenderer.php`.
- Modified: `config/crud.php`, `config/entity_icons.php`, `config/navigation.php` (Design folder leaves and purpose text, Diagrams `entities`, `full_reload`), `app/Http/Controllers/DiagramsController.php`, `app/Models/Project.php`, `app/Models/Feature.php`, `app/Services/ProjectExportService.php`, `app/Services/EntityRecordService.php`, `app/Services/SpineCheckout/{SpineCheckoutService,IndexRenderer}.php`, `docs/mcp.md`, plugin files.

---

### Task 1: Move Architecture to the Design folder

**Files:**
- Modify: `config/navigation.php` (Design folder: add a leaf `['label' => 'Architecture', 'route' => 'architectures.for-project', 'route_project_param' => 'project', 'icon' => 'abstract-26', 'icon_v8' => 'abstract-26', 'entities' => ['Architecture']]` modelled on the Strategic Baseline leaf; remove `Architecture` from the Diagrams leaf's `entities`; Design `purpose` becomes "How the solution is realized: UI designs, architecture, calls between systems and the data dictionary. Designs realize functional requirements; they are not requirements themselves."), `app/Http/Controllers/DiagramsController.php` (remove the Architecture section, `architectureSection()` and its use in `authorizeView`; the hub keeps State Flow and Swimlane Flow), `lang/en/ui.php` and `resources/views/pages/diagrams/index.blade.php` (remove Architecture-only text/links, keep anything shared)
- Test: `tests/Unit/NavProjectFoldersTest.php`, `tests/Feature/` hub test (new `tests/Feature/DiagramsHubTest.php` if none exists)

**Interfaces:**
- Produces: Design folder children in this order: `Screen`, `Journey`, `DataDictionary`, Architecture leaf (route `architectures.for-project`); Task 3 appends `SequenceDiagram` after it.

- [ ] **Step 1: Write the failing tests.** `NavProjectFoldersTest`: the Design folder's child keys are `Screen`, `Journey`, `DataDictionary`, `architectures.for-project`; the Diagrams leaf's entities are `StateFlow`, `SwimlaneFlow`. `test_the_diagrams_hub_no_longer_lists_architecture_and_still_lists_the_flows`; `test_the_architecture_page_still_opens_from_the_design_leaf` (GET `architectures.for-project`, assert OK).
- [ ] **Step 2: Run and see them fail.** Run: `php artisan test --filter="NavProjectFoldersTest|DiagramsHub"`. Expected: FAIL.
- [ ] **Step 3: Implement** the navigation and hub changes. A user who can view only Architecture must still reach it (the Design leaf is gated by the entity like other leaves).
- [ ] **Step 4: Run the tests.** Expected: PASS, then `php artisan test --filter="Guest|HelpGuide|Nav"` still passes.

### Task 2: Normaliser and Mermaid generator (pure logic)

**Files:**
- Create: `app/Services/SequenceDiagramNormalizer.php`, `app/Services/SequenceMermaidGenerator.php`
- Test: `tests/Unit/SequenceDiagramNormalizerTest.php`, `tests/Unit/SequenceMermaidGeneratorTest.php`

**Interfaces:**
- Produces: `SequenceDiagramNormalizer::normalize(mixed $participants, mixed $messages): array{participants: list<string>, messages: list<array<string, mixed>>}` (lenient) and `SequenceDiagramNormalizer::problems(array $normalized): list<string>` (strict, human sentences, empty when valid).
- Produces: `SequenceMermaidGenerator::generate(array $participants, array $messages): string`.
- Item shapes: message `{from, to, text, kind (call|reply|async), note}`; markers `{group: {type: alt|opt|loop, label}}`, `{else: label}`, `{end: true}`.

- [ ] **Step 1: Write the failing tests.**
  - Normaliser: `test_it_trims_drops_blank_items_and_defaults_the_kind`; `test_it_stores_participant_names_with_the_participants_spelling` (message `from: "dealer app"` → `"Dealer app"`); `test_problems_refuses_fewer_than_two_participants_blank_or_repeated_names`; `test_problems_refuses_unknown_participants_and_no_messages`; `test_problems_refuses_open_nested_empty_group_and_stray_else`; `test_a_valid_diagram_has_no_problems`.
  - Generator: `test_it_declares_participants_with_safe_ids_then_messages_in_order` (names `Dealer app`, `Payment "gateway"`, `خدمة`; asserts `participant P1 as Dealer app`, `P1->>P2: Hold funds`, `P2-->>P1: Held`, `P1-)P3: Notify`); `test_a_note_goes_over_the_receiver` (`Note over P2: …`); `test_groups_render_alt_else_end_opt_and_loop`; `test_text_is_made_single_line_and_safe` (newline → space, `;` and `#` replaced by their Mermaid entity codes `#59;` and `#35;`); `test_output_is_deterministic`.
- [ ] **Step 2: Run and see them fail.** Run: `php artisan test --filter="SequenceDiagramNormalizerTest|SequenceMermaidGeneratorTest"`. Expected: FAIL (classes missing).
- [ ] **Step 3: Implement** both classes. Normaliser leniency follows `DecisionTableNormalizer`; `problems()` returns one sentence per problem, each naming the 1-based message number where relevant.
- [ ] **Step 4: Run the tests.** Expected: PASS.

### Task 3: The record and its page in the Design folder

**Files:**
- Create: model, migration (`create_sequence_diagrams_table`: `project_id` FK, `title`, `description` nullable, `feature_id` nullable FK `nullOnDelete`, JSON `participants`, JSON `messages`, `status_id` nullable FK, audit columns, soft deletes, permissions copied from `StateFlow`), `SequenceDiagramData`, `SequenceDiagramViewData`, repository, controller, views (`form`, `details`, modals, `partials/form-content`, `partials/messages-editor`, `partials/view-content` showing the Mermaid like `state_flows/partials/view-content.blade.php`)
- Modify: `config/crud.php` (`SequenceDiagram`, `nav` false, `use_modals` false, controller), `config/entity_icons.php`, `config/navigation.php` (`full_reload` gets `sequence_diagrams`; Design folder gets the leaf `['entity' => 'SequenceDiagram']` after Architecture), `app/Models/Project.php (`sequenceDiagrams()`), `app/Models/Feature.php` (`sequenceDiagrams()`), `lang/en/ui.php` labels
- Test: `tests/Feature/SequenceDiagramTest.php`

**Interfaces:**
- Consumes: Task 2 normaliser and generator.
- Produces: `SequenceDiagram` with `normalized(): array`, `mermaid(): string`, relations `project()`, `feature()`, `status()`; entity name `SequenceDiagram`; routes `sequence_diagrams.{create,edit,show,index}`.

- [ ] **Step 1: Write the failing tests** in `SequenceDiagramTest`: `test_a_valid_diagram_is_saved_and_normalised`; `test_validation_refuses_unknown_participant_one_participant_no_messages_open_group`; `test_a_diagram_survives_deleting_its_feature` (feature link nulled); `test_a_feature_can_have_two_diagrams`; `test_mermaid_comes_from_the_stored_data`; `test_the_pages_render` (create/edit/show; edit and show assert a participant name, create asserts the editor marker `data-sequence-editor`); `test_the_design_folder_lists_sequence_diagrams` (nav child keys end with `SequenceDiagram`).
- [ ] **Step 2: Run and see them fail.** Run: `php artisan test --filter=SequenceDiagramTest`. Expected: FAIL.
- [ ] **Step 3: Scaffold and implement.** Scaffold per Global Constraints, then: DTO `rules()` + `after()` calls `SequenceDiagramNormalizer::problems()` on the normalised input and adds each as an error on `messages` (participant count/blank/repeat problems on `participants`); model `saving` hook normalises (as `DecisionTable`); `feature_id` is a `select?` of `Feature`. Messages editor: add/remove participant and message rows, from/to selects refilled from the participant inputs, group-marker rows (open group, else, end), inline JS like `decision_tables/partials/table-editor.blade.php`; when a participant is renamed, selects keep the position's new name.
- [ ] **Step 4: Run the tests.** Expected: PASS. Also run `node --check` on the extracted editor script.
- [ ] **Step 5: Commit `database/database.sqlite`, then run `php artisan migrate`** and `php artisan route:clear`.

### Task 4: Export pack, MCP and spine checkout

**Files:**
- Modify: `app/Services/ProjectExportService.php` (eager load `sequenceDiagrams.feature`, `sequenceDiagrams.status`; pack key `sequence_diagrams`: list of `['model' => SequenceDiagram, 'mermaid' => string]` sorted by title, case-insensitive; update the docblock), `app/Services/EntityRecordService.php` (`describe` special case for `participants` and `messages` with help text; `show` adds `mermaid` for `SequenceDiagram`; reference title already falls back), `app/Services/SpineCheckout/SpineCheckoutService.php` (`PACK_ENTITIES` `'sequence_diagrams' => 'SequenceDiagram'`; `SequenceDiagram::class` in `tracked()`; `SequencesRenderer` in `standardRenderers()`; deprecated diagrams dropped next to `withoutRetired`), `app/Services/SpineCheckout/IndexRenderer.php` (group `Sequence diagrams` → `design/sequences.md`; one guide line when the file exists), `docs/mcp.md` (file row and tool note)
- Create: `app/Services/SpineCheckout/SequencesRenderer.php`
- Test: `tests/Feature/SpineCheckoutTest.php`, `tests/Feature/McpServerTest.php`, `tests/Feature/SequenceDiagramTest.php`

**Interfaces:**
- Consumes: Task 3 model.
- Produces: pack key `sequence_diagrams`; file `design/sequences.md` with records `#<id> <title>`, fields `status`, `feature` (the feature's code), `description`, then a fenced `mermaid` block.

- [ ] **Step 1: Write the failing tests.** Export: `test_the_export_pack_carries_sequence_diagrams_sorted_by_title`. MCP: `test_describe_entity_and_create_record_work_for_sequence_diagrams`, `test_a_sequence_diagram_with_an_unknown_participant_is_refused`, `test_get_record_on_a_sequence_diagram_returns_its_mermaid`. Checkout: `test_no_sequences_file_when_there_are_none`, `test_sequences_md_holds_the_mermaid_and_the_feature_code`, `test_a_deprecated_diagram_is_left_out_and_deprecating_moves_the_token`, `test_editing_one_message_changes_only_sequences_md`, `test_user_without_view_permission_gets_no_sequences_file`, `test_index_lists_sequence_diagrams_when_present_and_is_unchanged_when_absent`.
- [ ] **Step 2: Run and see them fail.** Run: `php artisan test --filter="SequenceDiagramTest|McpServerTest|SpineCheckoutTest"`. Expected: the new tests FAIL.
- [ ] **Step 3: Implement** as listed. Index lines: `- #<id> | <title> | <status code> | design/sequences.md`.
- [ ] **Step 4: Run the tests.** Expected: PASS.

### Task 5: Plugin text, version and full verification

**Files:**
- Modify: `plugin/need-spine/skills/need-spine/SKILL.md` ("Reading the requirements": `design/sequences.md`, when present, holds the order of calls between systems; follow it for integrations), `plugin/need-spine/hooks/reminder.md` (extend rule 6 by one clause), `plugin/need-spine/.claude-plugin/plugin.json` (`0.9.0`), `plugin/need-spine/README.md` (Versions entry `0.9.0`)

- [ ] **Step 1: Edit the plugin texts and version.**
- [ ] **Step 2: Verify.** Run: `php artisan test` and `node --test plugin/need-spine/scripts/spine-hash.test.cjs plugin/need-spine/hooks/session-start.test.cjs`. Expected: all pass. `grep -c "sequences.md" plugin/need-spine/skills/need-spine/SKILL.md plugin/need-spine/hooks/reminder.md` prints non-zero for both.

---

## Self-review notes

- **Spec coverage:** record and fields, normaliser, generator (Tasks 2, 3); UI as a Design-folder leaf and Architecture moved to Design (1, 3); MCP, export, checkout, index, token, permissions, deprecated handling (4); plugin and version (5); migration and database-commit rule (3, Global Constraints). Out of scope as in the spec: participant links, nesting, import, checks against process flows.
- **Spec amended while planning:** the page is a Design-folder leaf and Architecture moves there from the Diagrams hub (the analysis/design line: could the business confirm it without knowing the technology); deprecated diagrams are skipped, not listed in `retired.md`.
- **Type consistency:** `normalize`/`problems`/`generate` (Task 2) are the only inputs of Tasks 3 and 4; pack key `sequence_diagrams` is named the same in Task 3's export, checkout and tests.
