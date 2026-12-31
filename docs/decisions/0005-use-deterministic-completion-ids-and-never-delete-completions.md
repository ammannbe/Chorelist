# 0005 – Use deterministic ids for occurrence completions and never delete completions

- Status: accepted
- Date: 2026-11-01
- Source: AGENTS.md «Schedule» and «Sync architecture», `Completion::occurrenceId` in `app/Models/Completion.php` and `occurrenceId()` in `resources/js/schedule.js`, commit `1a36147`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

Ids are generated on the client (UUID v7). Two members can complete the same occurrence while offline, which would create two documents for one occurrence.

## Decision

A completion of an occurrence gets a UUID v5 (URL namespace) of `"<task id>:<occurrence>"`, computed the same way in PHP and JS. Members completing the same occurrence offline end up with one document; the server state wins. Completions are never deleted: undo sets `type: undone`, completing again sets it back; the occurrence never changes. The server rejects occurrence completions with another id.

## Consequences

Extra and on-demand completions (no occurrence) keep random ids. Changing the id scheme would split existing data; both implementations must stay identical.
