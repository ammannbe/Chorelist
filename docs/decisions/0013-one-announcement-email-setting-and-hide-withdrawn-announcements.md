# 0013 – One e-mail setting for announcements; hide withdrawn announcements instead of deleting them

- Status: accepted
- Date: 2026-11-15
- Source: commit `3085ed2` (body), AGENTS.md «Announcements from the AccountManager». Reconstructed on 2026-12-31 from git history and project docs.

## Context

The first version (commit `5d0bff7`) used the mail channel of the notification kind plus an opt-out flag, and deleted announcements that disappeared from the AccountManager.

## Decision

Aligned with Shoppinglist and RecipeManager: news by e-mail is one setting `users.announcement_emails` (`all` | `maintenance` (default) | `none`); the unsubscribe link sets `none`. Push and e-mail only for announcements published at most `ANNOUNCEMENTS_SEND_MAX_AGE_DAYS` (7) ago (replacing the hours setting). Withdrawn announcements get `withdrawn_at` and are hidden, never deleted.

## Alternatives considered

- Mail channel per kind + opt-out flag – replaced; existing users migrated (mail checked → all, unsubscribed → none, otherwise maintenance).
- Deleting withdrawn copies – replaced, so one that comes back is shown again but never sent twice.

## Consequences

Reads and deliveries of withdrawn announcements stay in the database.
