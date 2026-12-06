# Glossary and Decision Tables Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a Glossary (`GlossaryTerm`) and Decision tables (`DecisionTable`) to BAssist, reachable from the UI, the MCP tools and the spine checkout.

**Architecture:** Both are ordinary CRUD entities scaffolded with `make:entity` (convention layer: `CrudEntityRegistry`, `config/crud.php`), so MCP's generic record tools see them without MCP code. The decision table keeps its grid as JSON, like `DataDictionary`, with a lenient normaliser and DTO validation. The checkout gets two renderers, two tracked tables and two pack sections.

**Tech Stack:** Laravel, Spatie Laravel Data DTOs, Blade, laravel/mcp, PHPUnit (`php artisan test`).

**Spec:** `docs/superpowers/specs/2026-12-06-glossary-and-decision-tables-design.md`

## Global Constraints

- Both records are **optional**: a project with neither keeps working and no readiness check turns blocking (`glossary_captured` is severity `info`).
- Status is a string `draft` | `active` | `retired` using `BusinessRuleStatus` (default `draft`), not `status_id`. Retired records are **not exported to the checkout** (the renderers and the index skip them); they stay in BAssist and in the export pack, and retiring one still moves the freshness token.
- A decision table's `business_rule_id` is nullable and **not unique**; deleting the rule sets it to null.
- Hit policies: `unique`, `first`, `any` only; default `unique`. A cell is text; `-` means any value.
- Glossary `term` is unique within a project, case-insensitive; the same term is allowed in another project.
- Checkout content stays deterministic (same data, same bytes, LF only, no timestamps); files exist only when records exist.
- Both new sections obey `EntityAccess` view permission like every other section.
- New migrations: copy `role_entity_permissions` from an existing entity the way `2026_08_23_094900_create_data_dictionaries_table.php` does. **Commit `database/database.sqlite` before running any migration** (repository rule); no commit is made by the executor unless the user asks, so ask once before the first `php artisan migrate`.
- Tests use `tests/Concerns/SeedsSpineProject.php` (`seedSpineProject`, `actAsTenantAdmin`) and `->fresh()` models.
- No commits unless the user asks; the plan's commit steps are checkpoints.

## Review Focus

- A project with no glossary and no tables: checkout, index, readiness and MCP behave exactly as before (no empty files, no new gap counted).
- A decision table posted over MCP with a missing cell, a duplicate key or no rows: refused with a clear message, nothing stored half-formed.
- A table with Arabic text or a `|` character in a cell: the Markdown rendering keeps the table intact.
- Two projects with the same term: no cross-project collision; a user without view permission sees neither in the checkout.
- Editing one cell of one table changes only `decision-tables.md`, and the freshness token moves.

---

### Task 1: Glossary term entity

**Files:**
- Create (by `make:entity`, then edit): `app/Models/GlossaryTerm.php`, `app/Repositories/GlossaryTermRepository.php`, `app/Data/GlossaryTermData.php`, `app/Data/GlossaryTermViewData.php`, `database/migrations/<date>_create_glossary_terms_table.php`
- Modify: `config/crud.php` (entry `GlossaryTerm`), `config/navigation.php` (leaf in `radd`, after `Stakeholder`), `config/entity_icons.php`, `lang/en/ui.php` (labels), `app/Models/Project.php` (`glossaryTerms(): HasMany`)
- Test: `tests/Feature/GlossaryTermTest.php`

**Interfaces:**
- Produces: model `App\Models\GlossaryTerm` (fillable `project_id`, `term`, `definition`, `aliases`, `avoid`, `status`; `$displayField = 'term'`; attributes `#[Commentable]`, `#[Tracked]`, trait `BelongsToTenant`); `Project::glossaryTerms()`; entity name `GlossaryTerm` in `CrudEntityRegistry`.

- [ ] **Step 1: Write the failing tests** in `GlossaryTermTest`: `test_a_term_is_created_listed_and_updated_through_the_entity_service` (via `EntityRecordService`: create, list with `project_id`, update, assert the saved `status` defaults to `draft`), `test_the_same_term_is_refused_twice_in_a_project_but_allowed_in_another` (case-insensitive: "Patch" then "patch"), `test_describe_entity_lists_the_glossary_fields`, `test_the_navigation_has_a_glossary_leaf_after_stakeholder_in_requirements_modeling`.
- [ ] **Step 2: Run and see them fail.** Run: `php artisan test --filter=GlossaryTermTest`. Expected: FAIL (entity not found).
- [ ] **Step 3: Scaffold.** Run `php artisan make:entity GlossaryTerm --profile=virtual --fields="term:string,definition:text,aliases:text?,avoid:text?,status:string" --display=term --no-nav`, then in the generated files: add `project_id` (foreign key, same as `BusinessRuleData`), the `Commentable`/`Tracked`/`BelongsToTenant` setup copied from `BusinessRule`, status default `BusinessRuleStatus::default()` in `booted()` as `BusinessRule` does, a DTO unique rule on `term` scoped to `project_id` ignoring the current id and case, and the migration's permissions copy from `BusinessRule`.
- [ ] **Step 4: Wire the menu and labels.** Add the `config/crud.php` entry (copy `BusinessRule`'s: `'home' => false, 'nav' => false`), the `radd` leaf in `config/navigation.php` (`'entity' => 'GlossaryTerm'` after `Stakeholder`), an icon, and the `ui.*` labels.
- [ ] **Step 5: Ask the user once** before running the migration (commit `database/database.sqlite` first, per the repository rule), then run it.
- [ ] **Step 6: Run the tests.** Run: `php artisan test --filter=GlossaryTermTest`. Expected: PASS.
- [ ] **Step 7: Checkpoint.**

### Task 2: Decision table entity

**Files:**
- Create: `app/Models/DecisionTable.php`, `app/Repositories/DecisionTableRepository.php`, `app/Data/DecisionTableData.php`, `app/Data/DecisionTableViewData.php`, `app/Services/DecisionTableNormalizer.php`, `app/Http/Controllers/DecisionTableController.php`, `database/migrations/<date>_create_decision_tables_table.php`, `resources/views/pages/decision_tables/{form,details}.blade.php` plus the `partials/table-editor.blade.php` row grid (patterned on `pages/data_dictionaries/partials/dictionary-editor.blade.php`)
- Modify: `config/crud.php` (entry with `'controller' => DecisionTableController::class, 'use_modals' => false`, like `DataDictionary`), `config/entity_icons.php`, `lang/en/ui.php`, `app/Models/Project.php` (`decisionTables()`), `app/Models/BusinessRule.php` (`decisionTables(): HasMany`)
- Test: `tests/Unit/DecisionTableNormalizerTest.php`, `tests/Feature/DecisionTableTest.php`

**Interfaces:**
- Produces: `DecisionTable` (fillable `project_id`, `title`, `description`, `business_rule_id`, `hit_policy`, `conditions`, `outcomes`, `rows`, `status`; casts `conditions`/`outcomes`/`rows` to array; `normalized(): array{conditions: list<array{key:string,label:string}>, outcomes: list<array{key:string,label:string}>, rows: list<array{when: array<string,string>, then: array<string,string>, note: string}>}`); `DecisionTableNormalizer::normalize(array $conditions, array $outcomes, array $rows): array` returning that shape; `DecisionTable::HIT_POLICIES = ['unique','first','any']`; `markdown(): string` (the table as GitHub Markdown, `|` in a cell written `\|`, newlines in a cell as a space).

- [ ] **Step 1: Write the failing tests.**
  - Unit: `test_normalizer_drops_blank_rows_and_pads_missing_cells`, `test_normalizer_keeps_order_and_trims_text`.
  - Feature: `test_a_valid_table_is_saved_and_shown`, `test_validation_refuses_no_rows_no_condition_duplicate_keys_and_an_unknown_hit_policy`, `test_a_table_can_link_to_a_rule_and_survives_deleting_the_rule` (link becomes null), `test_markdown_escapes_pipes_and_keeps_arabic_text`.
- [ ] **Step 2: Run and see them fail.** Run: `php artisan test --filter="DecisionTable"`. Expected: FAIL (classes not found).
- [ ] **Step 3: Scaffold and implement** as in Task 1 (`make:entity DecisionTable --profile=material --fields="title:string,description:text?,business_rule_id:foreignId:BusinessRule:select?,hit_policy:string,status:string" --display=title --no-nav`), then add the three JSON columns, the casts, the normaliser, DTO `rules()` for the validation above, the controller (redirect modal routes to the full pages exactly as `DataDictionaryController` does) and the row-grid editor (add/remove condition columns, outcome columns and rows; plain inputs).
- [ ] **Step 4: Ask the user once** about the migration (database committed first), run it, then run the tests. Expected: PASS.
- [ ] **Step 5: Checkpoint.**

### Task 3: Rules hub section, export pack and MCP

**Files:**
- Modify: `app/Http/Controllers/GuardrailsController.php` (a `DecisionTable` section after `BusinessRule`), `lang/en/ui.php`, `app/Services/ProjectExportService.php` (eager-load `glossaryTerms`, `decisionTables.businessRule`; pack keys `glossary`, `decision_tables`), `app/Mcp/Tools/GetRecordTool.php` (or the service it calls) so a `DecisionTable` record also carries `markdown`
- Test: `tests/Feature/McpServerTest.php`, `tests/Feature/GuardrailHubScopeTest.php` (or a new `tests/Feature/DecisionTableHubTest.php`)

**Interfaces:**
- Consumes: Task 1 `GlossaryTerm`, Task 2 `DecisionTable::markdown()`.
- Produces: pack keys `glossary` (Collection of `GlossaryTerm` sorted by `term`, case-insensitive) and `decision_tables` (Collection of `DecisionTable` sorted by `title`); both include retired ones.

- [ ] **Step 1: Write the failing tests.**
  - Hub: `test_rules_hub_lists_decision_tables_for_a_user_who_can_view_them`.
  - MCP: `test_describe_entity_and_create_record_work_for_glossary_and_decision_tables`, `test_a_decision_table_with_a_missing_row_cell_is_padded_and_one_with_no_rows_is_refused`, `test_get_record_on_a_decision_table_returns_its_markdown`, `test_list_records_filters_glossary_by_project`.
  - Export: `test_the_export_pack_carries_glossary_and_decision_tables`.
- [ ] **Step 2: Run and see them fail.** Run: `php artisan test --filter="McpServerTest|DecisionTableHub"`. Expected: FAIL.
- [ ] **Step 3: Implement** the hub section (same shape as the `BusinessRule` one), the pack sections and the `markdown` field on `get-record` for `DecisionTable`.
- [ ] **Step 4: Run the tests.** Expected: PASS.
- [ ] **Step 5: Checkpoint.**

### Task 4: Spine checkout files

**Files:**
- Create: `app/Services/SpineCheckout/GlossaryRenderer.php` (`glossary.md`), `app/Services/SpineCheckout/DecisionTablesRenderer.php` (`decision-tables.md`)
- Modify: `app/Services/SpineCheckout/SpineCheckoutService.php` (`PACK_ENTITIES` `'glossary' => 'GlossaryTerm'`, `'decision_tables' => 'DecisionTable'`; `GlossaryTerm::class`, `DecisionTable::class` in `tracked()`; both renderers in `standardRenderers()`), `app/Services/SpineCheckout/IndexRenderer.php` (groups `Glossary` → `glossary.md`, `Decision tables` → `decision-tables.md`), `docs/mcp.md` (file rows)
- Test: `tests/Feature/SpineCheckoutTest.php`

**Interfaces:**
- Consumes: pack keys from Task 3; `SpineMarkdown::record/section/document/ref`.
- Produces: `glossary.md` records `#<id> <term>` with fields `status`, `definition`, `also called`, `avoid`; `decision-tables.md` records `#<id> <title>` with fields `status`, `hit policy`, `rule` (`#<rule id> <rule title>`), `description`, then the Markdown table, and each row's `note` as a line after the table.

- [ ] **Step 1: Write the failing tests:** `test_no_glossary_or_decision_table_files_when_there_are_none`, `test_glossary_md_lists_terms_with_aliases_and_avoid`, `test_decision_tables_md_renders_the_table_and_its_rule`, `test_retired_terms_and_tables_are_left_out_of_the_checkout_and_retiring_moves_the_token`, `test_editing_one_cell_changes_only_decision_tables_md`, `test_adding_a_term_moves_the_change_token`, `test_editing_a_cell_moves_the_change_token`, `test_user_without_view_permission_gets_neither_file`, `test_index_lists_glossary_and_decision_tables_when_present_and_is_unchanged_when_absent`.
- [ ] **Step 2: Run and see them fail.** Run: `php artisan test --filter=SpineCheckoutTest`. Expected: the new tests FAIL.
- [ ] **Step 3: Implement** the two renderers, the pack and token entries and the index groups.
- [ ] **Step 4: Run the whole checkout and MCP tests.** Run: `php artisan test --filter="SpineMarkdownTest|SpineCheckoutTest|McpServerTest"`. Expected: PASS.
- [ ] **Step 5: Checkpoint.**

### Task 5: Readiness, plugin text and version

**Files:**
- Modify: `app/Services/ProjectReadinessService.php` (`glossary_captured`, severity `info`, next to `rules_captured`; add to the key-to-entity map near line 673), `lang/en/ui.php` (`readiness_no_glossary`), `plugin/need-spine/skills/need-spine/SKILL.md` ("Reading the requirements": use the glossary's terms exactly, read `decision-tables.md` for a rule that has a table), `plugin/need-spine/hooks/reminder.md` (extend rule 6 by one sentence), `plugin/need-spine/skills/spine-checkout/SKILL.md` (the file list, if it names files), `plugin/need-spine/.claude-plugin/plugin.json` (`0.8.0`), `plugin/need-spine/README.md` (Versions entry `0.8.0`), `docs/superpowers/specs/2026-12-06-glossary-and-decision-tables-design.md` ("Measured/Pilot" unchanged)
- Test: `tests/Feature/ProjectReadinessTest.php` (or the file that tests `rules_captured`)

**Interfaces:**
- Consumes: Task 1 model. Produces: readiness item key `glossary_captured`.

- [ ] **Step 1: Write the failing test** `test_glossary_captured_is_an_info_item_and_clears_with_a_term` (and not counted as a blocking gap).
- [ ] **Step 2: Run it and see it fail.** Run: `php artisan test --filter=glossary_captured`. Expected: FAIL.
- [ ] **Step 3: Implement** the check and edit the plugin texts. The process diagram `docs/need-spine-process-v2.html` is not changed: no skill, phase or tool in it is added or removed (a wording line only).
- [ ] **Step 4: Verify.** Run: `php artisan test` and `node --test plugin/need-spine/scripts/spine-hash.test.cjs plugin/need-spine/hooks/session-start.test.cjs`. Expected: all pass. `grep -c "glossary" plugin/need-spine/skills/need-spine/SKILL.md plugin/need-spine/hooks/reminder.md` prints a non-zero count for both.
- [ ] **Step 5: Checkpoint.**

---

## Self-review notes

- **Spec coverage:** records and fields (Tasks 1, 2), placement in menu and hub (1, 3), MCP (3), export pack (3), checkout files, index, token, permissions (4), readiness info check, plugin text, version (5), migrations and database-commit rule (1, 2, Global Constraints). Out of scope as in the spec: feature links, overlap detection, Gherkin generation, term-usage scanning.
- **Spec amended while planning:** status is the rule lifecycle string, not `status_id`; the hub shows sections, not tabs; retired items are skipped by the checkout (user decision), while business rules keep listing theirs.
- **Type consistency:** `DecisionTable::normalized()` and `markdown()` (Task 2) are the only consumers' inputs in Tasks 3 and 4; pack keys `glossary` and `decision_tables` are named the same in Tasks 3 and 4.
