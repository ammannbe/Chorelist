# 0011 – Return `''` from `User::getAuthPassword()` for accounts without password

- Status: accepted
- Date: 2026-11-08
- Source: commit `01f2800` (after the temporary diagnostics in `b60bcee`), `getAuthPassword()` in `app/Models/User.php`, AGENTS.md «Linked accounts are SSO-only» (Remember-me bullet). Reconstructed on 2026-12-31 from git history and project docs.

## Context

Linked (SSO-only) accounts have no password. They were signed out whenever the session expired, although they had a remember cookie.

## Decision

`User::getAuthPassword()` returns `$this->password ?? ''`. Laravel's `SessionGuard::userFromRecaller()` refuses users whose password is not a string, so `null` broke the remember-me login. Same in RecipeManager, Shoppinglist and AccountManager.

## Consequences

Looks like a needless cast, but removing it signs out every passwordless user at session expiry. Covered by `RememberLoginTest`.
