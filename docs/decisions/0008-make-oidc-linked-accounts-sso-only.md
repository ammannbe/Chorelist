# 0008 – Make accounts linked to the OIDC login SSO-only

- Status: accepted
- Date: 2026-11-07
- Source: commit `229ada9` (body: port of the RecipeManager rules), AGENTS.md «Linked accounts are SSO-only», `App\Auth\OidcAccount`, migration `2026_11_10_090000_remove_local_login_from_linked_accounts`. Reconstructed on 2026-12-31 from git history and project docs.

## Context

The optional OIDC login (commit `c22f3a6`) links existing local accounts. A linked account that keeps a password or passkeys has two ways in.

## Decision

Same rules as RecipeManager: linking removes the password and passkeys, rotates the remember token, deletes reset tokens and ends other sessions. Password and passkey logins of linked accounts are refused with "This account is connected to :provider. Sign in with :provider."; password reset sends a notice instead of a token. Unlinking needs an OIDC login within 15 minutes and a new password. The `User` model and the passkey creation throw for linked accounts.

## Alternatives considered

- Generic `auth.failed` for linked accounts – not chosen: the message reveals only "linked or not" for existing addresses, which registration and the reset page tell anyway; the login stays rate limited.

## Consequences

Emergency addresses (`AUTH_LOCAL_EMERGENCY_EMAILS`) must stay unlinked. Way back without the provider: `users:unlink-oidc`, then "Forgot your password?".
