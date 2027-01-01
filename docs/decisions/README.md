# Decision log

One file per decision: `NNNN-short-kebab-title.md` (4 digits, never reused, never renumbered).
AGENTS.md says **what applies**; this folder says **why** and what was rejected.

## When to write one

- A non-obvious choice between real alternatives (architecture, library, data model, process, security trade-off).
- Something a future reader would "fix" because it looks wrong, but is deliberate.
- Reversing or narrowing an earlier decision (new file; mark the old one `superseded by NNNN`).

Not for: gotchas without a choice, how-to steps (→ AGENTS.md / docs), task status.

## Rules

- Append-only: never rewrite history. Change `Status` and add a short note instead.
- Keep it short (about 10–30 lines). Facts only; write "Not recorded." instead of guessing a rationale.
- Sources must be reachable from the repo for every colleague: commits, PR/issue numbers, files in this repo. Never cite local files, personal notes or paths outside the repo. If a decision was made in conversation, name who and when (e.g. "Decided by Benjamin, 2026-12-30"). Reconstructed entries say so under `Source`.
- AGENTS.md keeps the one-line rule and links the decision (`see decisions/NNNN`).
- Before changing deliberate behaviour: read the index below, open the matching file.

## Template

See `0000-template.md`.

## Index

| ID | Title | Status | Date |
|----|-------|--------|------|
| 0001 | [Build an offline-first PWA on Blade, Alpine.js and RxDB (no SPA, no Livewire)](0001-build-an-offline-first-pwa-without-spa-or-livewire.md) | accepted | 2026-11-01 |
| 0002 | [Do not assign tasks; every member may edit tasks and complete them for others](0002-do-not-assign-tasks-to-members.md) | accepted | 2026-11-01 |
| 0003 | [No minus points for missed dates; ask before awarding early or extra completions](0003-no-minus-points-and-ask-before-extra-points.md) | accepted | 2026-11-01 |
| 0004 | [Model schedules on iCalendar, without a CalDAV backend; subscribe as VEVENTs](0004-model-schedules-on-icalendar-without-caldav.md) | accepted | 2026-11-01 |
| 0005 | [Use deterministic ids for occurrence completions and never delete completions](0005-use-deterministic-completion-ids-and-never-delete-completions.md) | accepted | 2026-11-01 |
| 0006 | [Implement the schedule rules twice (PHP and JS) with one shared fixture](0006-implement-the-schedule-rules-on-server-and-client.md) | accepted | 2026-11-01 |
| 0007 | [Keep household access as list memberships (`direct = false`)](0007-keep-household-access-as-list-memberships.md) | accepted | 2026-11-07 |
| 0008 | [Make accounts linked to the OIDC login SSO-only](0008-make-oidc-linked-accounts-sso-only.md) | accepted | 2026-11-07 |
| 0009 | [Always apply AccountManager API answers; version-check webhooks only](0009-always-apply-account-manager-api-answers.md) | accepted | 2026-11-07 |
| 0010 | [Manage the account at the bottom of the settings; no name editing](0010-manage-the-account-in-the-settings-without-name-editing.md) | accepted | 2026-11-07 |
| 0011 | [Return `''` from `User::getAuthPassword()` for accounts without password](0011-return-an-empty-string-as-auth-password.md) | accepted | 2026-11-08 |
| 0012 | [Keep announcements and their read state out of RxDB](0012-keep-announcements-out-of-rxdb.md) | accepted | 2026-11-14 |
| 0013 | [One e-mail setting for announcements; hide withdrawn announcements instead of deleting them](0013-one-announcement-email-setting-and-hide-withdrawn-announcements.md) | accepted | 2026-11-15 |
| 0014 | [Run push notification buttons through a signed URL on the server](0014-run-push-actions-through-a-signed-url.md) | accepted | 2026-12-04 |
| 0015 | [Build the rows of a view only while it is shown](0015-build-view-rows-only-while-shown.md) | accepted | 2026-12-23 |
| 0016 | [One tasks view with a list switcher instead of the tabs Upcoming and Lists](0016-one-tasks-view-with-a-list-switcher.md) | accepted | 2026-12-24 |
| 0017 | [Serve the web app manifest from a controller with `APP_NAME`](0017-serve-the-manifest-from-a-controller-with-app-name.md) | accepted | 2026-12-24 |
| 0018 | [Delete the owner's shared lists by default when the account is deleted](0018-delete-shared-lists-by-default-when-the-owner-is-deleted.md) | accepted | 2026-12-26 |
| 0019 | [Answer `app_user.deleted` synchronously and refuse linked and protected users](0019-refuse-app-user-deletion-of-linked-and-protected-users.md) | accepted | 2026-12-26 |
| 0020 | [Open the task search from a magnifier next to the «+», docked above the tab bar](0020-place-the-task-search-bottom-right.md) | accepted | 2026-12-27 |
| 0021 | [Show the SSO profile picture by its URL only; keep only https URLs on the issuer](0021-show-the-sso-profile-picture-by-url-only.md) | accepted | 2027-01-01 |
