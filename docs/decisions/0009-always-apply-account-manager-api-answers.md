# 0009 – Always apply AccountManager API answers; version-check webhooks only

- Status: accepted
- Date: 2026-11-07
- Source: commit `441d0d7` (body), AGENTS.md «Households from the AccountManager» and «Entitlements from the AccountManager». Reconstructed on 2026-12-31 from git history and project docs.

## Context

Mirrored households and entitlements carry a version. Webhooks may arrive late or out of order; the AccountManager may also restore a backup and go back to lower versions.

## Decision

Webhooks apply only a `version` above the stored one. API answers (sign-in sync, `entitlements:sync`, `households:sync`, lookups) are the current truth and always replace the stored state, also with a lower version.

## Alternatives considered

- The version check for every source (the first implementation in `282f609`: webhooks `>`, API answers `>=`) – replaced: API answers are the current truth, e.g. after the AccountManager restored a backup (commit `441d0d7`).

## Consequences

A stale webhook cannot overwrite newer data, and the daily sync repairs any divergence. Failures of the AccountManager keep the last state.
