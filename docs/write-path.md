# The write path

Every create and update that comes from outside goes through two methods on the repository:

```php
$repository->createFromInput($input);        // returns what create() returns (the new model)
$repository->updateFromInput($id, $input);   // returns the record after the change
```

Both do the same three steps, in this order:

1. **Validate** the input against the entity's edit DTO (`EntityValidator`, see [validation.md](validation.md)).
2. **Tenant guard**: refuse a payload that points at a record of another tenant (`TenantPayloadGuard`, see [tenancy.md](tenancy.md)).
3. Call the repository's own `create()` / `update()`.

## Who calls it

| Caller | File |
|--------|------|
| Web forms (page and modal) | `BaseController::store()` / `update()` |
| Livewire entity form | `Livewire\EntityForm::save()` |
| REST API | `Api\BaseApiController::store()` / `update()` |
| MCP tools (AI assistants) | `EntityRecordService::create()` / `update()` |

Callers pass the raw input. They do not validate and do not call the tenant guard themselves.
Before this, each of the four repeated the three steps, so a new caller could forget the guard.

## Rules

- A new way to write records (an import, another API) calls `createFromInput()` / `updateFromInput()`. Do not call `create()` / `update()` with unvalidated input.
- A repository that needs extra work on save (pivot sync, editor rows) still overrides `create()` / `update()`. It receives a payload that is already validated and tenant-checked.
- `create()` / `update()` stay public for code that builds its own trusted payload (seeders, services that copy records).
- Permission checks (may this user create / update?) stay with the caller. See `EntityAccess::abilityFor()`.
