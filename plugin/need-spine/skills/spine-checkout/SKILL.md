---
name: spine-checkout
description: "This skill should be used to write or refresh the project's requirements as files in the code project, or to check whether that copy is still current, for example \"check out the requirements\", \"refresh the spine files\", \"is the checkout current\", \"spine checkout\", or runs /spine-checkout. It writes a read-only snapshot of BAssist into docs/spine so later reads need no queries.\n"
argument-hint: "[status]"
---

# Spine checkout

Write the requirements held in BAssist into the code project as a small set of Markdown files that are easy for an AI to read: `index.md` first, then one file per purpose, and one self-contained file per feature. It is a read-only shortcut. BAssist stays the source of truth: comments, answers and every change still go through BAssist, and nothing in these files is ever pushed back.

With the argument `status`, only say whether the checkout is current (steps 1 to 3 below, and nothing is written).

## Steps

1. Read `.need-spine.json` for the BAssist project (`bassist_project_id`) and the folder (`spine_dir`, default `docs/spine`). If there is no binding, say to run `/spine-init` first and stop.
2. **Fast check.** If `<spine_dir>/MANIFEST.json` exists, call `get-checkout-status`. If its `change_token` equals the one in the manifest, the checkout is **current**: say so (with `checked_out_at`) and stop. Anything else, or no manifest, continues.
3. **Exact check.** Call `get-checkout-manifest`. Run `node "${CLAUDE_PLUGIN_ROOT}/scripts/spine-hash.cjs" <spine_dir>` to hash the local files (it ignores line-ending differences). Compare, file by file, three things: the manifest's hash, the hash recorded in the local `MANIFEST.json`, and the hash on disk.
   - Same hash everywhere: that file is current.
   - The manifest differs from the local manifest, the disk matches the local manifest: **stale**, to be refreshed.
   - The disk differs from the local manifest: the file was **edited by hand**. Stop and ask: BAssist is the source of truth, so say what the file contains that BAssist does not, and offer to raise it as a comment in BAssist (a requirements finding) before the file is overwritten. Do not overwrite without the user's answer.
   - If every file is current but the token differed (a comment alone moves it): say **current**, save the new `change_token` and `checked_out_at` into `MANIFEST.json`, and stop.
   - For `status`, report current or stale and list the files that differ, then stop.
4. **Refresh.** For each stale or missing file call `get-checkout-file` and write the `content` exactly as returned, with LF line endings and no changes (never reword, reformat or add to it). Delete local files that are no longer in the manifest. Write `MANIFEST.json` last:

   ```json
   {
     "project": { "id": 6, "name": "Used Cars Auction" },
     "checked_out_at": "<server_time from get-checkout-manifest>",
     "change_token": "<change_token from get-checkout-manifest>",
     "source_hash": "<source_hash from get-checkout-manifest>",
     "files": [{ "path": "index.md", "hash": "<hash>" }]
   }
   ```

   Use the server's time and token, never the local clock. If the call to `get-checkout-manifest` and the file fetches happened while someone changed BAssist, the next check simply reports stale; that is safe.
5. Report the files written, changed or deleted as a short list (or "nothing changed"). If a file in the folder disagrees with what you wrote, say so.
6. The first time, say: the folder is generated, read-only and should be committed with the code; `git diff docs/spine` after a refresh shows exactly which requirements moved. If the project has a `.gitattributes`, offer to add `docs/spine/** text eol=lf` so Windows checkouts keep the files byte-identical; do not change it without a yes.

## Rules

- Never edit a checked-out file. A change to a requirement starts in BAssist (`/spine-change`, or the BAssist screens); then run `/spine-checkout` again.
- The files hold requirements only. Comment counts and thread status, assumption status at the build gate, and all writes always use the BAssist tools, not these files.
- `open-items.md` changes with every comment. That is expected; do not treat it as a sign that the requirements moved.
- A checkout does not replace `/spine-pull`: feature files for tests still come from `get-gherkin`.
