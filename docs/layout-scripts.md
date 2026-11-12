# Layout scripts (metronic9)

The layout `resources/views/themes/metronic9/template.blade.php` used to hold about 1,400 lines of
inline JavaScript. That script now lives in three files under
`resources/views/themes/metronic9/partials/scripts/`:

| File | What it holds |
|------|---------------|
| `modal.blade.php` | The shared modal host (`#mianModal`): sizes, side sheet, backdrop, open / close, the nested modal stack, record navigation, `reloadDataTables()` |
| `quick-create.blade.php` | Quick Create session table, the modal form save (classic and Livewire) |
| `help-drawer.blade.php` | Help drawer and the guide keyboard shortcuts |

## They are one script

The layout includes the three files inside a single `<script data-navigate-once>` tag. So they share
one scope, exactly as before: a function in one file can call a function in another, and the page sees
`openModal`, `closeModal`, `reloadDataTables`, `helpDrawerElement` and `isHelpDrawerOpen` as globals.
The rendered script is the same text as before the split.

`modal.blade.php` also includes three older partials that both themes share
(`pages/partials/modal-record-nav-script`, `modal-close-guard-script`, `modal-stack-script`). They read
and write `modalReturnUrl` and call `openModal` / `closeModal` in that same scope.

## Why these are not Vite modules yet

A module has its own scope. Moving this code to `resources/js` means deciding which functions become
exports, replacing the shared `modalReturnUrl` variable with a small state object, passing the
translated strings in from Blade, and doing the same for the metronic8 layout, which includes the same
three shared partials. That needs a pass in the browser over every modal flow (open, nested open, save,
quick create, close guard, record navigation, help drawer), because the automated tests do not run
JavaScript. It is listed as open work in [review-2026-11.md](review-2026-11.md).

## Rules when editing

- Put new modal code in `modal.blade.php`, not in the layout.
- Keep Blade expressions (`@json(__('...'))`) to translated strings.
- Do not wrap a file in its own `<script>` tag or function: the other files rely on its names.
