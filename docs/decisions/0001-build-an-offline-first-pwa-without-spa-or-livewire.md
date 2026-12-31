# 0001 – Build an offline-first PWA on Blade, Alpine.js and RxDB (no SPA, no Livewire)

- Status: accepted
- Date: 2026-11-01
- Source: `docs/concept.md` (stack line), AGENTS.md «Stack» and «Sync architecture», commit `1a36147`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

The app must work without a connection on phones and run on shared hosting with KeyHelp (PHP-FPM and cron, no long running processes, no websockets). Shoppinglist already solved the same problem.

## Decision

Same stack and sync architecture as Shoppinglist: one Laravel app serves the app shell and an HTTP sync API; the UI reads and writes only a local RxDB database (IndexedDB) that replicates in the background. Frontend is Blade + Alpine.js + Tailwind. Conflicts: the server accepts a push only if the assumed version matches, otherwise the server state wins. Mails and pushes are queued and run by the minute cron.

## Alternatives considered

- Livewire or an SPA framework – excluded in AGENTS.md «Stack» because the app must work offline. Further comparison not recorded.

## Consequences

Every synced field must exist in the RxDB schema, the resource document and the resource rules; schema changes need a version bump and migration (AGENTS.md «Rules»). No realtime push of changes between members: they arrive on the next replication run.
