# 0020 – Open the task search from a magnifier next to the «+», docked above the tab bar

- Status: accepted
- Date: 2026-12-27
- Source: PR #6 (merge `fb1ff1e`, commits `4e9389e`, `b876ed0`), AGENTS.md «Navigation» (Search; Benjamin 2026-12-27). Reconstructed on 2026-12-31 from git history and project docs.

## Context

The task views needed a search. The top row is already full (list switcher, filter, sort, «…»).

## Decision

Decided by Benjamin, 2026-12-27, same pattern as Shoppinglist's `item-search.js`: a magnifier left of the «+» on the tasks tab (in the «+»'s place on History and Collection dates, not on Statistics) opens a non-modal `<dialog>` docked above the tab bar with the shared `<x-search-field>`. It filters live, combined with the filter/sort popovers.

## Alternatives considered

- A search bar on top – would push the rows down, the switcher row is full.

## Consequences

`body.has-task-search` sets `--task-search-space`, which toasts, the update notice and the install hint must add. Any route change closes the search and clears it.
