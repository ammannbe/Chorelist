# 0002 – Do not assign tasks; every member may edit tasks and complete them for others

- Status: accepted
- Date: 2026-11-01
- Source: `docs/concept.md` «Entscheide» (Zuständigkeit, Bearbeiten, Für andere erledigen), AGENTS.md «Data model» and «Ranking and suggestions». Reconstructed on 2026-12-31 from git history and project docs.

## Context

Chore apps (the concept names Flatastic as model) usually assign tasks to people. Chorelist had to decide who is responsible for a task and who may change it.

## Decision

- No responsibility: everybody does what they want. Personal suggestions ("For you") are computed on the device only, are never stored and are shown only to the person.
- Every member may create, change and delete tasks; the history shows who. Name, icon and ranking of a list and its members belong to the owner.
- Completing for another member is allowed: `completions.user_id` gets the points, `entered_by_id` records who entered it ("eingetragen von").

## Alternatives considered

- Fixed assignment or rotation per task – not chosen; further reasons not recorded.

## Consequences

Fairness comes from the points ranking (fair share by days present) and the suggestions, not from a schedule of people. A completion with points can only be changed by the member it counts for or the one who entered it.
