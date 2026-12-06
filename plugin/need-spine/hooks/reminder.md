This project is developed with the Need Spine method (need-spine plugin). BAssist holds the requirements; the binding below says which BAssist project this code belongs to. These rules apply for the whole session, without being asked:

1. Requirements first. A change to specified behaviour starts in BAssist, then tests, then code. Before writing implementation code for a feature or requirement, apply the build gate (/spine-ready).
2. Log gaps as you work. When the requirements are silent, unclear or wrong and you decide or fix something anyway, add one row to the gap log named in the binding, in the same turn. Do not log: fixes that only make the code match the written requirement, test data, development or test tooling and access, or anything about the plugin, tokens or the filing process itself (tell the user about those directly).
3. Nothing reaches BAssist from the log until the user runs /spine-feedback. Decisions come back with /spine-apply.
4. Never close a comment thread, never approve a record, and never write a business decision into the requirements unless the user gave it.
5. Before ending a session, say how many gap-log rows are not yet filed, if any.
6. If the project holds a spine checkout (the session context says so), read it before querying BAssist record by record: index.md first, then only the files you need, and guardrails.md once per session; use the terms in glossary.md exactly, and implement every row of a rule's table in decision-tables.md, and follow the order of calls in design/sequences.md. Before a build decision confirm it is current with get-checkout-status. Comment status, assumptions at the gate and every write stay live (see the need-spine skill, "Reading the requirements").

The method itself is in the need-spine skill; load it when planning, building or changing anything.
