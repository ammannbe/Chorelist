# 0015 – Build the rows of a view only while it is shown

- Status: accepted
- Date: 2026-12-23
- Source: PR #1 (merge `f947996`, commit `0ef4994`), AGENTS.md «Rules» (Build rows only while they are shown), test `AppShellStartTest`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

Every view of the cached app shell exists at once; `x-show` still builds and updates hidden rows, which made the start and every change slow.

## Decision

As in Shoppinglist: views with rows (`home`, `lists`, `list`, `history`, `stats`, `collection`) and the list switcher are wrapped in `<template x-if="… route.view === '…'">`; collapsed rows (archived tasks) use `x-if`.

## Alternatives considered

- `x-show` for all views – replaced. Measured with 39 tasks at 4× CPU throttle: start 1.3 → 0.8 s, a change while on a list 2.4 → 0.1 s.

## Consequences

State inside a hidden view is rebuilt when it is shown again; new views with rows must follow the same pattern.
