# 0012 – Keep announcements and their read state out of RxDB

- Status: accepted
- Date: 2026-11-14
- Source: commit `5d0bff7`, AGENTS.md «Announcements from the AccountManager» (App bullet), `resources/js/announcements.js`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

Announcements from the AccountManager must be readable offline. All other app data replicates through RxDB.

## Decision

`GET /announcements` and `POST /announcements/reads` are plain endpoints. `resources/js/announcements.js` keeps the last answer and pending reads per account in `localStorage` and sends them when online; images go through the workbox runtime cache `announcement-images`.

## Alternatives considered

- A synced RxDB collection – not used: announcements are read-only data plus one flag per user.

## Consequences

No schema, sync resource or replication run needed; a new device starts with an empty cache until it is online.
