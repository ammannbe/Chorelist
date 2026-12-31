# 0007 – Keep household access as list memberships (`direct = false`)

- Status: accepted
- Date: 2026-11-07
- Source: commit `4e573eb` (body), merge `68b1b6c`, AGENTS.md «Households». Reconstructed on 2026-12-31 from git history and project docs.

## Context

Lists can be shared with a household, so all its members (also later ones) get access. Sync, notifications, reminders, ranking and the calendar are all built on list memberships.

## Decision

Access through a household is materialised as `task_list_user` rows with `direct = false` (`TaskList::syncHouseholdMembers()`), recomputed on every share or member change. Commit `4e573eb`: so pull/push, notifications and reminders include it and removed members lose the list on the next sync.

## Alternatives considered

- Resolving household access at query time – not chosen; every consumer of memberships would need to know households.

## Consequences

Members through a household cannot leave the list or be removed from it (422); they leave the household. Removing a direct member who is also in a shared household only clears `direct`. Every household change must call the membership sync.
