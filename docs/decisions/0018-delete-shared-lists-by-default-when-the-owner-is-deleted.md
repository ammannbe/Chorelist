# 0018 – Delete the owner's shared lists by default when the account is deleted

- Status: accepted
- Date: 2026-12-26
- Source: PR #5 (merge `caccb55`, commits `73d635e`, `e99f7a2`, `0e443a6`), `App\Services\UserDeletion` (`DEFAULT_MODE`), AGENTS.md «Entitlements from the AccountManager» (`shared_content`) and «Data model». Reconstructed on 2026-12-31 from git history and project docs.

## Context

The AccountManager's deletion webhooks gained an optional `shared_content` choice (`delete` or `transfer`). Account deletion from the settings and from `user.deleted` share one code path (`UserDeletion`).

## Decision

- Private lists (no other member) are deleted for good with tasks, completions and history.
- Own shared lists follow `shared_content`: `delete` soft deletes them for all members (`owner_id` null, the tombstone reaches their devices); `transfer` hands them over (direct members first, then the longest membership, then the lowest user id).
- Missing or unknown value = `DEFAULT_MODE` = `delete`, Chorelist's behaviour before the choice. "Delete account" in the settings uses the default.

## Alternatives considered

- `transfer` as default (Shoppinglist's default) – not adopted; Chorelist kept its previous behaviour. Further reasons not recorded.

## Consequences

Deliberate difference to Shoppinglist; do not "align" it without a decision. Members lose shared lists of a deleted owner unless the AccountManager sends `transfer`.
