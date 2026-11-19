# Screen flow (clicks and journeys)

Application feature (BAssist-specific), part of the design layer (`docs/design-layer.md`).

## Why

How screens connect used to be typed into each screen's description ("FLOW: step 2 of 5", "REACHED FROM", "LEADS TO"). That text drifts when a screen is renamed, cannot be read by tools, and shows no map. The flow is now **data**; the diagrams and the "reached from / leads to" lists are derived from it.

## Model

```
Screen ─ has ─> ScreenElement ─ target_screen_id ─> Screen      (the click)
Journey ─ has ─> JourneyStep ─ screen_id ─────────> Screen
                            └─ via_element_id ────> ScreenElement (the click that led here)
```

| Piece | Holds |
|-------|-------|
| `screen_elements.target_screen_id` | The click: the screen this element leads to. Any element can lead somewhere (a tile is a column, not a button). Same project only; anything else is dropped on save. |
| `screen_elements.target_condition` | When the click applies only to some users or data, for example "user holds both brands". Shown on the arrow. |
| `Journey` | A named path: title, actor, goal, status. Steps are its children. |
| `JourneyStep` | `screen_id` (required), `position`, `phase` (groups steps), `note`, and optional `via_element_id`. Left at 0, `position` goes to the end of the journey. |

"Step 3 of 5" is the step's position; it is never typed. A screen can be in several journeys, and a journey may visit a screen twice (screen 3, popup 3a, screen 3 again).

## Checks

`ScreenFlowService::journeyIssues()` compares each step with the one before it:

- A step with a `via_element_id`: the click must be on the previous step's screen, must have a target, and the target must be this step's screen.
- A step without one: some element on the previous screen must lead to this screen.

`JourneyStepRepository` also refuses, at save time, a click whose target is a different screen than the step's. Issues for a whole journey are shown on its page and returned by MCP `get-record` (`issues`); an empty list means the journey follows the designs.

## Views (all derived)

- **Journey map**: Mermaid `journey`, one section per phase, one task per step labelled with the screen's title. The actor is not in the Mermaid text (Mermaid would pin its legend to the left and cost width); the pages show it as a legend under the chart. Mermaid needs a score from 1 to 5 per task; BAssist has no satisfaction data, so every step gets the neutral 3. The chart is for reading the path, not for the scores.
- **Screen flow**: Mermaid `flowchart LR`, screens as boxes (popups and panels as pills, recognised by "(popup)" or "(panel)" in the title) and clicks as labelled arrows.
- **Steps table**: each step links to its screen page.
- **Screen page**: the element list has a **Leads to** column.
- MCP `get-record` on a Journey returns `mermaid` and `issues`.

Drawing is done in the browser by `resources/js/journey-diagram.js` (Mermaid, already a dependency). The server owns the text.

## Editing

- **Clicks**: the screen form's element tree, **⋯** menu, **Leads to** and **Only when**. A form or API client that does not send these fields leaves the stored clicks alone; sending an empty value clears one. MCP: `update-record` on a `ScreenElement` with `target_screen_id` / `target_condition`.
- **Journeys and steps**: the standard forms (`Journey` under Design in the menu; `JourneyStep` records through MCP or its own form).

## Known limits

- One target per element. A button that goes to different screens for different users (screen L2's compare button: screen 4 for an official Toyota, L3 for others) needs one element per outcome, or a second target field later.
- A popup that returns to whichever screen opened it (4a is used from 4, L3 and 5a) has no single target on its Close button; it is left without one.
- The journey map has no click-through; the steps table beside it carries the links.
