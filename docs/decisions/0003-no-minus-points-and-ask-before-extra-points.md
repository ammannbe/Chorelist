# 0003 – No minus points for missed dates; ask before awarding early or extra completions

- Status: accepted
- Date: 2026-11-01
- Source: `docs/concept.md` «Entscheide» (Minuspunkte, Extra-Erledigungen), AGENTS.md «Schedule». Reconstructed on 2026-12-31 from git history and project docs.

## Context

Points drive the ranking. Missed occurrences and completions before an occurrence has started both affect it.

## Decision

- No minus points. Older open occurrences count as missed and are shown in the history and statistics only.
- Completing before the occurrence started asks: "in advance" (counts for that date) or "extra" (more points, the next date stays). Extra completions are limited to 3 per task, member and day (`CompletionResource::plausible`).

## Alternatives considered

- Minus points for missed dates – rejected in the concept; reason not recorded.

## Consequences

The ranking only grows; missed work is visible but not punished. Points are copied into the completion, so later changes of a task's points keep the ranking.
