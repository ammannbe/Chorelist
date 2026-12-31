# 0016 – One tasks view with a list switcher instead of the tabs Upcoming and Lists

- Status: accepted
- Date: 2026-12-24
- Source: PR #3 (merge `e4eb05c`, commits `a771c2d`, `b1af9c1`), AGENTS.md «Navigation» (Benjamin's brief, Dec 2026). Reconstructed on 2026-12-31 from git history and project docs.

## Context

The app had separate tabs Upcoming and Lists. Shoppinglist uses one «Alle Listen» view with a switcher.

## Decision

Decided by Benjamin (Dec 2026), like Shoppinglist: tabs Tasks (`#/` = «Alle Aufgaben»), History, Statistics, Collection dates. Each tab shows all lists or the list chosen in the switcher on top; the choice is part of the hash and goes along to the other tabs, nothing is stored. Filter and sort are icon buttons with popovers next to the switcher. List management moved to «Listen verwalten» (`#/lists`).

## Alternatives considered

- The former tabs Upcoming and Lists – replaced.

## Consequences

The header has no list title or edit button; list actions are in the «…» next to the switcher. Deep links (`#/list/<id>`, `#/task/<id>`) stay unchanged. Pure rules in `resources/js/navigation.js`.
