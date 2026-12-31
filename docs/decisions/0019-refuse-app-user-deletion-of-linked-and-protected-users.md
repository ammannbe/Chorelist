# 0019 – Answer `app_user.deleted` synchronously and refuse linked and protected users

- Status: accepted
- Date: 2026-12-26
- Source: PR #5 (merge `caccb55`, commit `df703c7`), AGENTS.md «Entitlements from the AccountManager» (`app_user.deleted`), test `AccountManagerAppUserDeletionTest`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

A moderator in the AccountManager can delete a reported local user of this app. The AccountManager waits 10 s for the answer and does not retry.

## Decision

Handled synchronously: 200 `deleted` / `not_found`, or 409 `refused` with a reason, checked in this order: `mismatch` (e-mail given and not the user's), `linked` (`oidc_sub` set: only `user.deleted` of the person may delete it), `protected` (`AUTH_LOCAL_EMERGENCY_EMAILS`, the app's only admins). The event id is claimed first, so a repeated `event_id` never deletes; a refused or failed event is released. Deletion reuses `UserDeletion`, logs only user id and event id. Same as Shoppinglist.

## Consequences

Moderators cannot remove SSO users or emergency accounts through this path.
