---
name: spine-change
description: "This skill should be used when the user asks for a change to behaviour that is already specified or built, for example \"the client now wants\", \"change how X works\", \"add this to the existing feature\", \"raise a change request\", or runs /spine-change.\n"
argument-hint: "[what should change]"
---

# Handle a change

Take a requested change through the spine before any code is touched.

1. Restate the change in one sentence and confirm it.
2. Find what it touches: search BAssist (`list-records` with `search`, then `get-lineage`) for the stakeholder need, features, requirements and scenarios involved. If nothing matches, this is new scope: start from the business need with the need-spine skill instead.
3. Show the impact: the records affected, and the tests and code that trace to them (search the repository for their codes).
4. Once the user agrees, in BAssist:
   - create a `ChangeRequest` linked to the stakeholder need;
   - set the affected items to need revision;
   - revise the requirements, scenarios and acceptance criteria with the user, interviewing as the need-spine skill describes ("How to ask"): question the change before drafting it, and propose the revised behaviour yourself for the user to correct.
5. If the revision was substantial, offer `/spine-goldfish` on the changed feature before the items go back to agreed. Get the user's agreement to return the items to agreed. Do not approve on their behalf.
6. Only then pull the updated feature files (spine-pull), update the tests, and change the code.
7. Mark replaced items deprecated rather than deleting them.

A typo fix, refactor or dependency update that changes no specified behaviour needs none of this; say so and proceed.
