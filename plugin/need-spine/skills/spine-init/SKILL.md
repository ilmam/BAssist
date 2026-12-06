---
name: spine-init
description: "This skill should be used once per code project to connect it to its BAssist project: \"set up Need Spine here\", \"bind this project to BAssist\", \"initialise the spine\", or runs /spine-init. It writes a small binding file so the method applies in every session without copying rules into CLAUDE.md.\n"
argument-hint: "[BAssist project name or code]"
---

# Bind this code project to BAssist

The method rules live in this plugin, not in the project. A project only needs to say which BAssist project it implements and where a few things are. That is the binding file, `.need-spine.json`, at the project root. When it exists, the plugin puts the working rules and the binding into context at the start of every session.

## Steps

1. Check the connection with `list-projects`. If the BAssist tools are missing or refuse the token, stop and say what to fix (the connector's URL and token; see the plugin README). Do not write the file.
2. Choose the BAssist project: the argument if given, otherwise ask which of the listed projects this code implements.
3. Look at the repository to propose the rest. Do not guess silently; show what you found:
   - `features_dir`: where `.feature` files live, or should live;
   - `test_command`: how the tests are run (for example `dotnet test`, `php artisan test`, `npm test`);
   - `gap_log`: `docs/requirements-gaps.md` unless the project already uses another file;
   - `spine_dir`: `docs/spine` unless the project keeps generated documents elsewhere (where `/spine-checkout` writes the requirements as files).
4. Show the proposed file and write it once the user agrees:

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

   The id belongs to one BAssist installation. If `list-projects` later shows a different id for the same name (for example after moving to another server), trust the name and correct the file.
5. Create the gap log with its header row if it does not exist (layout in the spine-feedback skill).
   Offer the first requirements checkout: say in one line that `/spine-checkout` writes the requirements into `spine_dir` as files Claude can read without querying BAssist, and run it on a yes (follow the spine-checkout skill).
6. If the project's `CLAUDE.md` contains Need Spine method rules copied in earlier (gates, gap logging, feedback rules), show those lines and offer to remove them: the plugin supplies them now, and two copies drift apart. Leave everything else in `CLAUDE.md` alone, and do not create one.
7. Offer the delivery guardrails: say in one line what they are (tests for every scenario, a commit-time check, a CI template, the gap log) and that they can go in now or later with `/spine-guardrails`, at any stage of the project. On a yes, follow the spine-guardrails skill. On a no, move on; do not ask again in this session.
8. Say that the binding takes effect in the next session, and that the file holds no secrets and should be committed with the code.

## What belongs where

| Where | What |
|---|---|
| This plugin | The method: lineage, gates, gap logging, feedback, applying decisions |
| `.need-spine.json` | Which BAssist project, feature-file folder, test command, gap log, checkout folder |
| `CLAUDE.md` | Only what is particular to this codebase: framework conventions, folder layout, naming, things to avoid |
| BAssist | The requirements |

Never put a token or the BAssist address in the binding file.
